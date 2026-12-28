import express from 'express';
import cors from 'cors';
import qrcode from 'qrcode';
import pino from 'pino';
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';
import makeWASocket, {
    DisconnectReason,
    useMultiFileAuthState,
    fetchLatestBaileysVersion,
    Browsers
} from '@whiskeysockets/baileys';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

const app = express();
const PORT = process.env.PORT || 3001;
const SESSIONS_DIR = path.join(__dirname, 'sessions', 'auth_info_baileys');

app.use(cors());
app.use(express.json({ limit: '50mb' }));
app.use(express.urlencoded({ extended: true, limit: '50mb' }));

// Logger Baileys (silent / minimal agar log tidak banjir)
const logger = pino({ level: 'silent' });

// Global state
let sock = null;
let qrRaw = null;
let qrImageBase64 = null;
let connectionState = 'disconnected'; // 'disconnected', 'scan_qr', 'connecting', 'connected'
let connectedUser = null;
let connectedAt = null;
let reconnectTimer = null;
let isStarting = false;
let lastDisconnectCode = null;
let sessionWritable = true;
let sessionError = null;
const groupMetadataCache = new Map();
const GROUP_CACHE_TTL_MS = 5 * 60 * 1000;

async function getCachedGroupMetadata(jid) {
    const cached = groupMetadataCache.get(jid);
    if (cached && cached.expiresAt > Date.now()) {
        return cached.data;
    }
    return undefined;
}

/**
 * Pastikan folder sesi dapat dibuat dan ditulis oleh user proses saat ini.
 */
function ensureSessionDirWritable() {
    try {
        if (!fs.existsSync(SESSIONS_DIR)) {
            fs.mkdirSync(SESSIONS_DIR, { recursive: true });
        }
        const probeFile = path.join(SESSIONS_DIR, '.write_probe');
        fs.writeFileSync(probeFile, 'ok');
        fs.unlinkSync(probeFile);
        sessionWritable = true;
        sessionError = null;
        return true;
    } catch (err) {
        sessionWritable = false;
        sessionError = `Folder sesi WA tidak dapat ditulis (${err.code || 'IO_ERROR'}): ${SESSIONS_DIR}. Jalankan perbaikan izin folder di server.`;
        console.error('[WA-Gateway] ' + sessionError, err.message);
        return false;
    }
}

/**
 * Tutup dan bersihkan listener socket lama agar tidak terjadi ghost reconnect / socket ganda.
 */
function teardownOldSocket() {
    if (!sock) return;
    try {
        sock.ev.removeAllListeners('connection.update');
        sock.ev.removeAllListeners('creds.update');
    } catch (ignore) {}
    try {
        sock.end();
    } catch (ignore) {}
    sock = null;
}

/**
 * Jadwalkan reconnect tunggal (anti double timer)
 */
function scheduleReconnect(delayMs, reason = '') {
    if (reconnectTimer) {
        clearTimeout(reconnectTimer);
        reconnectTimer = null;
    }
    reconnectTimer = setTimeout(() => {
        reconnectTimer = null;
        if (reason) {
            console.log(`[WA-Gateway] Mencoba menghubungkan kembali (${reason})...`);
        }
        startWASocket();
    }, delayMs);
}

/**
 * Format nomor HP atau JID Grup ke format WhatsApp JID
 * contoh:
 *   08123456789       -> 628123456789@s.whatsapp.net
 *   120363xxxx@g.us   -> 120363xxxx@g.us (Grup WhatsApp)
 */
function formatToJid(number) {
    if (!number) return null;
    const raw = String(number).trim();
    if (!raw) return null;

    // Izinkan langsung JID Grup (@g.us) atau JID Personal (@s.whatsapp.net / @lid)
    if (/@(g\.us|s\.whatsapp\.net|lid)$/i.test(raw)) {
        const safeJid = raw.replace(/\s+/g, '');
        return safeJid.length > 6 ? safeJid : null;
    }

    let clean = raw.replace(/[^0-9]/g, '');
    if (!clean) return null;
    if (clean.startsWith('0')) {
        clean = '62' + clean.slice(1);
    } else if (clean.startsWith('8')) {
        clean = '62' + clean;
    }
    return clean + '@s.whatsapp.net';
}

/**
 * Inisialisasi WhatsApp Baileys Socket
 */
async function startWASocket() {
    if (isStarting) {
        return;
    }
    isStarting = true;

    try {
        if (reconnectTimer) {
            clearTimeout(reconnectTimer);
            reconnectTimer = null;
        }

        if (!ensureSessionDirWritable()) {
            connectionState = 'disconnected';
            isStarting = false;
            scheduleReconnect(15000, 'retry cek izin folder sesi');
            return;
        }

        teardownOldSocket();

        const { state, saveCreds } = await useMultiFileAuthState(SESSIONS_DIR);
        const { version, isLatest } = await fetchLatestBaileysVersion();

        connectionState = 'connecting';
        console.log(`[WA-Gateway] Memulai Baileys v${version.join('.')} (Latest: ${isLatest})...`);

        const currentSock = makeWASocket({
            version,
            logger,
            auth: state,
            browser: Browsers.macOS('Desktop'),
            syncFullHistory: false,
            generateHighQualityLinkPreview: false,
            connectTimeoutMs: 60000,
            defaultQueryTimeoutMs: 60000,
            cachedGroupMetadata: getCachedGroupMetadata,
        });
        sock = currentSock;

        currentSock.ev.on('groups.update', (updates) => {
            for (const u of updates || []) {
                if (u?.id) groupMetadataCache.delete(u.id);
            }
        });
        currentSock.ev.on('group-participants.update', (ev) => {
            if (ev?.id) groupMetadataCache.delete(ev.id);
        });

        // Simpan pembaruan kredensial sesi secara aman (anti unhandled rejection)
        currentSock.ev.on('creds.update', async () => {
            try {
                await saveCreds();
                sessionWritable = true;
                sessionError = null;
            } catch (err) {
                sessionWritable = false;
                sessionError = `Gagal menyimpan sesi WA (${err.code || 'WRITE_ERROR'}): ${err.message}`;
                console.error('[WA-Gateway] ' + sessionError);
            }
        });

        // Pantau perubahan status koneksi
        currentSock.ev.on('connection.update', async (update) => {
            // Abaikan event dari socket lama yang sudah digantikan
            if (sock !== currentSock) {
                return;
            }

            const { connection, lastDisconnect, qr } = update;

            // Jika menerima QR code baru
            if (qr) {
                qrRaw = qr;
                connectionState = 'scan_qr';
                try {
                    qrImageBase64 = await qrcode.toDataURL(qr, { margin: 2, scale: 8 });
                    console.log('[WA-Gateway] QR Code baru siap di-scan.');
                } catch (err) {
                    console.error('[WA-Gateway] Gagal mengonversi QR ke Base64:', err);
                }
            }

            if (connection === 'close') {
                const statusCode = lastDisconnect?.error?.output?.statusCode;
                lastDisconnectCode = statusCode ?? null;
                const isLoggedOut = statusCode === DisconnectReason.loggedOut || statusCode === 401;
                const isRestartRequired = statusCode === DisconnectReason.restartRequired || statusCode === 515;
                const isBadSession = statusCode === DisconnectReason.badSession || statusCode === 405;

                console.log(`[WA-Gateway] Koneksi ditutup (Kode: ${statusCode}). LoggedOut: ${isLoggedOut}, RestartReq: ${isRestartRequired}`);

                connectedUser = null;
                qrRaw = null;
                qrImageBase64 = null;

                if (isLoggedOut || isBadSession) {
                    connectionState = 'disconnected';
                    console.log('[WA-Gateway] Sesi tidak valid / logout. Menghapus sesi lama & membuat QR baru...');
                    clearSession();
                    scheduleReconnect(2000, 'sesi baru setelah logout/invalid');
                } else if (isRestartRequired) {
                    // Kode 515 adalah restart normal setelah scan QR berhasil -> reconnect cepat!
                    connectionState = 'connecting';
                    scheduleReconnect(1000, 'stream restart 515 pasca-pairing');
                } else {
                    connectionState = 'disconnected';
                    scheduleReconnect(4000, `reconnect kode ${statusCode ?? 'unknown'}`);
                }
            } else if (connection === 'open') {
                console.log('[WA-Gateway] Terhubung ke WhatsApp!');
                connectionState = 'connected';
                lastDisconnectCode = null;
                qrRaw = null;
                qrImageBase64 = null;
                connectedAt = new Date().toISOString();

                const jid = currentSock.user?.id || '';
                const cleanPhone = jid.split(':')[0] || jid.split('@')[0];
                connectedUser = {
                    phone: cleanPhone,
                    name: currentSock.user?.name || 'WhatsApp Admin',
                    jid: jid,
                };
                console.log(`[WA-Gateway] Sesi aktif untuk nomor: ${cleanPhone}`);
            }
        });
    } catch (error) {
        console.error('[WA-Gateway] Fatal error saat inisialisasi Baileys:', error);
        connectionState = 'disconnected';
        scheduleReconnect(7000, 'recovery fatal init');
    } finally {
        isStarting = false;
    }
}

/**
 * Hapus folder sesi saat logout
 */
function clearSession() {
    try {
        if (fs.existsSync(SESSIONS_DIR)) {
            fs.rmSync(SESSIONS_DIR, { recursive: true, force: true });
            console.log('[WA-Gateway] Folder sesi dibersihkan.');
        }
    } catch (e) {
        console.error('[WA-Gateway] Gagal menghapus folder sesi:', e.message);
    }
}

// ======================== ENDPOINTS REST API ========================

// 1. Health check
app.get('/health', (req, res) => {
    res.json({
        status: 'ok',
        uptime: Math.round(process.uptime()),
        session_writable: sessionWritable,
        timestamp: new Date().toISOString(),
    });
});

// 2. Status koneksi & QR code
app.get('/api/status', (req, res) => {
    res.json({
        status: connectionState, // 'connected', 'scan_qr', 'connecting', 'disconnected'
        connected: connectionState === 'connected',
        user: connectedUser,
        qr_image: connectionState === 'scan_qr' ? qrImageBase64 : null,
        qr_raw: connectionState === 'scan_qr' ? qrRaw : null,
        connected_at: connectedAt,
        session_writable: sessionWritable,
        session_error: sessionError,
        last_disconnect_code: lastDisconnectCode,
        engine: 'Baileys Multi-Device Engine (Free & Open Source)',
    });
});

// 2b. Daftar Grup WhatsApp yang diikuti (untuk pilihan grup alert NOC)
app.get('/api/groups', async (req, res) => {
    if (connectionState !== 'connected' || !sock) {
        return res.status(503).json({
            success: false,
            message: 'WhatsApp Gateway belum terhubung.',
            groups: [],
        });
    }

    try {
        const participating = await sock.groupFetchAllParticipating();
        const nowTs = Date.now();
        for (const [gid, meta] of Object.entries(participating || {})) {
            groupMetadataCache.set(gid, { data: meta, expiresAt: nowTs + GROUP_CACHE_TTL_MS });
        }
        const groups = Object.values(participating || {})
            .map((g) => ({
                id: g.id,
                subject: g.subject || g.id,
                participants: Array.isArray(g.participants) ? g.participants.length : 0,
            }))
            .sort((a, b) => a.subject.localeCompare(b.subject));

        return res.json({
            success: true,
            groups,
        });
    } catch (error) {
        console.error('[WA-Gateway] Gagal mengambil daftar grup:', error.message);
        return res.status(500).json({
            success: false,
            message: 'Gagal memuat daftar grup WhatsApp: ' + error.message,
            groups: [],
        });
    }
});

// 3. Kirim Pesan (Teks & Gambar)
app.post('/api/send-message', async (req, res) => {
    if (connectionState !== 'connected' || !sock) {
        return res.status(503).json({
            success: false,
            message: 'WhatsApp Gateway belum terhubung. Silakan scan barcode terlebih dahulu.',
        });
    }

    const { phone, message, media_url } = req.body;

    if (!phone || !message) {
        return res.status(400).json({
            success: false,
            message: 'Nomor telepon (phone) dan pesan (message) wajib diisi.',
        });
    }

    const jid = formatToJid(phone);
    if (!jid) {
        return res.status(400).json({
            success: false,
            message: 'Format nomor telepon tidak valid.',
        });
    }

    try {
        let sentMessage = null;

        // Jika ada lampiran gambar
        if (media_url && typeof media_url === 'string' && media_url.trim() !== '') {
            sentMessage = await sock.sendMessage(jid, {
                image: { url: media_url.trim() },
                caption: message,
            });
        } else {
            // Teks saja
            sentMessage = await sock.sendMessage(jid, {
                text: message,
            });
        }

        return res.json({
            success: true,
            messageId: sentMessage?.key?.id,
            timestamp: new Date().toISOString(),
            recipient: jid,
        });
    } catch (error) {
        console.error(`[WA-Gateway] Gagal mengirim pesan ke ${jid}:`, error?.message, error?.data || '');
        return res.status(500).json({
            success: false,
            message: 'Gagal mengirim pesan: ' + (error?.message || 'unknown error'),
        });
    }
});

// 4. Logout / Putuskan koneksi
app.post('/api/logout', async (req, res) => {
    try {
        if (sock) {
            try {
                await sock.logout();
            } catch (ignore) {}
        }
        teardownOldSocket();
        clearSession();
        connectionState = 'disconnected';
        connectedUser = null;
        qrRaw = null;
        qrImageBase64 = null;

        scheduleReconnect(1500, 'manual logout');

        return res.json({
            success: true,
            message: 'Koneksi WhatsApp berhasil diputuskan. Sesi baru akan segera dibuat.',
        });
    } catch (e) {
        return res.status(500).json({
            success: false,
            message: 'Error saat logout: ' + e.message,
        });
    }
});

// 5. Restart service / socket
app.post('/api/restart', async (req, res) => {
    try {
        teardownOldSocket();
        connectionState = 'connecting';
        qrRaw = null;
        qrImageBase64 = null;
        scheduleReconnect(800, 'manual restart');
        return res.json({
            success: true,
            message: 'Layanan WhatsApp Gateway sedang direstart...',
        });
    } catch (e) {
        return res.status(500).json({
            success: false,
            message: 'Gagal restart: ' + e.message,
        });
    }
});

// Start Express HTTP Server
app.listen(PORT, '0.0.0.0', () => {
    console.log(`[WA-Gateway] Server berjalan di port ${PORT} (http://0.0.0.0:${PORT})`);
    startWASocket();
});
