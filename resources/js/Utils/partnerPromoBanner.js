import { generateQrDataUrl } from './partnerCredentialCard';

/**
 * Generator Banner Spanduk Resmi Mitra (Reseller / Biller / Biller+Reseller / Master Biller).
 *
 * - Background ungu-putih 100% Vektor Presisi (kurva Bezier & gradien murni), sehingga anti-buram & super tajam
 *   di layar maupun saat dicetak spanduk raksasa Ultra-HD 9000 x 3000 px (300 x 100 cm).
 * - Logo perusahaan otomatis dikonversi menjadi warna putih bersih langsung di atas latar ungu (tanpa kotak putih).
 * - Konten produk & layanan menyesuaikan otomatis status kemitraan tanpa menampilkan nominal harga.
 */

export const BANNER_BASE_W = 3600;
export const BANNER_BASE_H = 1200;
export const BANNER_PRINT_SCALE = 2.5; // 9000 x 3000 px (Ultra HD Print Ready)

const FONT = 'Inter, "Segoe UI", "Helvetica Neue", Arial, sans-serif';
const FONT_MONO = 'Consolas, "SFMono-Regular", ui-monospace, monospace';

const C = {
    deep: '#240447',
    royal: '#580ba6',
    vivid: '#8b17f0',
    fuchsia: '#c026d3',
    lilac: '#e9d5ff',
    gold: '#fbbf24',
    goldDeep: '#f59e0b',
    ink: '#1e0538',
    mutedInk: '#54467c',
    white: '#ffffff',
};

function rr(ctx, x, y, w, h, r) {
    const rad = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + rad, y);
    ctx.arcTo(x + w, y, x + w, y + h, rad);
    ctx.arcTo(x + w, y + h, x, y + h, rad);
    ctx.arcTo(x, y + h, x, y, rad);
    ctx.arcTo(x, y, x + w, y, rad);
    ctx.closePath();
}

function fitText(ctx, text, maxW, weight, startSize, minSize = 10) {
    let size = startSize;
    ctx.font = `${weight} ${size}px ${FONT}`;
    while (size > minSize && ctx.measureText(text).width > maxW) {
        size -= 1;
        ctx.font = `${weight} ${size}px ${FONT}`;
    }
    return size;
}

function truncate(ctx, text, maxW) {
    const s = String(text ?? '').trim();
    if (ctx.measureText(s).width <= maxW) return s;
    let out = s;
    while (out.length > 1 && ctx.measureText(`${out}…`).width > maxW) {
        out = out.slice(0, -1);
    }
    return `${out}…`;
}

function wrap(ctx, text, maxW, maxLines = 2) {
    const words = String(text ?? '').trim().split(/\s+/).filter(Boolean);
    if (!words.length) return [''];
    const lines = [];
    let cur = words[0];
    for (let i = 1; i < words.length; i++) {
        const t = `${cur} ${words[i]}`;
        if (ctx.measureText(t).width <= maxW) {
            cur = t;
        } else {
            lines.push(cur);
            cur = words[i];
            if (lines.length === maxLines - 1) {
                cur = words.slice(i).join(' ');
                break;
            }
        }
    }
    lines.push(cur);
    return lines.slice(0, maxLines).map((l) => truncate(ctx, l, maxW));
}

function loadImage(src) {
    return new Promise((resolve) => {
        if (!src) return resolve(null);
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = src;
    });
}

/**
 * Konversi logo perusahaan menjadi monokrom putih bersih dengan tetap menjaga anti-aliasing & proporsi asli,
 * sehingga tampil menyatu elegan di atas latar belakang ungu tanpa kotak putih.
 */
function tintLogoWhite(img, targetW, targetH) {
    const off = document.createElement('canvas');
    off.width = Math.max(1, Math.round(targetW));
    off.height = Math.max(1, Math.round(targetH));
    const octx = off.getContext('2d');
    if (!octx) return img;
    octx.imageSmoothingEnabled = true;
    octx.imageSmoothingQuality = 'high';
    octx.drawImage(img, 0, 0, off.width, off.height);
    octx.globalCompositeOperation = 'source-in';
    octx.fillStyle = '#ffffff';
    octx.fillRect(0, 0, off.width, off.height);
    return off;
}

export function resolveBannerShowcase(credential) {
    const promo = credential?.promo_banner || {};
    const type = credential?.partner_type || 'reseller';
    const canV = Boolean(promo.can_sell_vouchers ?? credential?.can_sell_vouchers);
    const canB = Boolean(promo.can_pay_bills ?? credential?.can_pay_bills);
    const isMaster = Boolean(promo.is_master ?? credential?.is_master);

    if (isMaster || type === 'master_biller') {
        return {
            eyebrow: 'MASTER BILLER & DISTRIBUTOR RESMI',
            headline: ['PUSAT VOUCHER WIFI', '& BAYAR TAGIHAN'],
            sub: 'Mitra distributor resmi: voucher WiFi, loket tagihan bulanan, pasang baru, hingga isi saldo & daftar sub-reseller.',
            highlights: ['Terdaftar Resmi Pusat', 'Proses Instan & Real-Time', 'Bukti Struk Sah'],
            panelTitle: 'LAYANAN & PRODUK RESMI TERSEDIA',
            panelSub: 'Lengkap • Cepat • Terpercaya',
            cols: 3,
            cards: [
                {
                    icon: 'wifi',
                    badge: 'TERSEDIA DI SINI',
                    accent: 'purple',
                    title: 'Voucher WiFi Hotspot',
                    desc: 'Pilihan paket jam-an, harian, mingguan, hingga bulanan. Koneksi kencang & stabil siap pakai.',
                },
                {
                    icon: 'receipt',
                    badge: 'LOKET RESMI',
                    accent: 'indigo',
                    title: 'Bayar Tagihan Bulanan',
                    desc: 'Loket resmi pembayaran tagihan internet warga. Aman, mudah, & tercatat otomatis di sistem.',
                },
                {
                    icon: 'bolt',
                    badge: 'REAL-TIME AKTIF',
                    accent: 'amber',
                    title: 'Buka Isolir Otomatis',
                    desc: 'Internet terhenti karena telat bayar? Lunasi di sini dan koneksi langsung aktif kembali seketika.',
                },
                {
                    icon: 'fiber',
                    badge: 'WIFI & AFFILIATE',
                    accent: 'emerald',
                    title: 'Pasang WiFi & Daftar Jadi Sales Affiliate',
                    desc: 'Melayani pasang baru WiFi fiber rumah/usaha & terbuka untuk daftar jadi Sales Affiliate resmi.',
                },
                {
                    icon: 'network',
                    badge: 'SALDO & KEMITRAAN',
                    accent: 'fuchsia',
                    title: 'Isi Saldo & Daftar Sub-Reseller',
                    desc: 'Melayani isi saldo mitra reseller/biller secara instan sekaligus pendaftaran sub-reseller baru.',
                },
                {
                    icon: 'shield',
                    badge: 'AMAN & NYAMAN',
                    accent: 'sky',
                    title: 'Jaringan Stabil & Terjamin',
                    desc: 'Didukung jalur fiber optik andal serta tim teknisi berpengalaman untuk kenyamanan pelanggan.',
                },
            ],
        };
    }

    if (canV && canB) {
        return {
            eyebrow: 'LOKET RESMI & AGEN VOUCHER WIFI',
            headline: ['VOUCHER WIFI &', 'BAYAR TAGIHAN'],
            sub: 'Satu tempat resmi untuk isi voucher internet WiFi harian maupun pembayaran tagihan bulanan tanpa antre.',
            highlights: ['Loket Terverifikasi', 'Aktif Seketika', 'Dilengkapi Struk Sah'],
            panelTitle: 'LAYANAN RESMI YANG KAMI TAWARKAN',
            panelSub: 'Praktis dalam 1 Loket',
            cols: 2,
            cards: [
                {
                    icon: 'wifi',
                    badge: 'PAKET LENGKAP',
                    accent: 'purple',
                    title: 'Voucher WiFi Hotspot Lengkap',
                    desc: 'Tersedia pilihan masa aktif jam-an, harian, mingguan, & bulanan untuk HP maupun laptop.',
                },
                {
                    icon: 'receipt',
                    badge: 'LOKET RESMI',
                    accent: 'indigo',
                    title: 'Pembayaran Tagihan Internet',
                    desc: 'Bayar tagihan bulanan cukup dengan nama atau ID pelanggan — aman & tercatat otomatis.',
                },
                {
                    icon: 'bolt',
                    badge: 'AKTIF OTOMATIS',
                    accent: 'amber',
                    title: 'Buka Isolir Instan & Struk Sah',
                    desc: 'Transaksi real-time langsung memulihkan koneksi internet beserta bukti struk pembayaran resmi.',
                },
                {
                    icon: 'fiber',
                    badge: 'PASANG & AFFILIATE',
                    accent: 'emerald',
                    title: 'Pasang WiFi Rumah & Daftar Jadi Sales Affiliate',
                    desc: 'Terima pendaftaran pasang baru WiFi fiber rumah/usaha & buka peluang daftar jadi Sales Affiliate.',
                },
            ],
        };
    }

    if (canB && !canV) {
        return {
            eyebrow: 'LOKET PEMBAYARAN TAGIHAN RESMI',
            headline: ['BAYAR TAGIHAN', 'INTERNET DI SINI'],
            sub: 'Loket resmi penerimaan pembayaran tagihan internet bulanan warga dengan proses instan, aman, & bukti struk sah.',
            highlights: ['Mitra Resmi Terdaftar', 'Langsung Lunas Real-Time', 'Bukti Struk Resmi'],
            panelTitle: 'KEUNGGULAN & LAYANAN LOKET RESMI',
            panelSub: 'Cepat • Aman • Terverifikasi',
            cols: 2,
            cards: [
                {
                    icon: 'receipt',
                    badge: 'TANPA ANTRE',
                    accent: 'purple',
                    title: 'Bayar Tagihan Bulanan',
                    desc: 'Cukup sebutkan nama atau ID pelanggan — proses cepat tanpa perlu antre atau transfer rumit.',
                },
                {
                    icon: 'bolt',
                    badge: 'AKTIF SEKETIKA',
                    accent: 'amber',
                    title: 'Buka Isolir Otomatis',
                    desc: 'Setelah pembayaran diproses di loket ini, koneksi internet pelanggan langsung menyala kembali.',
                },
                {
                    icon: 'shield',
                    badge: 'TERCATAT SISTEM',
                    accent: 'sky',
                    title: 'Bukti Pembayaran Resmi',
                    desc: 'Setiap pelunasan dilengkapi struk resmi & notifikasi sistem sebagai tanda bukti yang sah.',
                },
                {
                    icon: 'fiber',
                    badge: 'PASANG & AFFILIATE',
                    accent: 'emerald',
                    title: 'Pasang Baru WiFi & Daftar Jadi Sales Affiliate',
                    desc: 'Melayani pendaftaran pasang baru WiFi fiber rumah/toko serta ajakan daftar jadi Sales Affiliate.',
                },
            ],
        };
    }

    // Default: Reseller (Voucher + Daftar Pasang Baru)
    return {
        eyebrow: 'AGEN RESMI VOUCHER WIFI HOTSPOT',
        headline: ['SEDIA VOUCHER WIFI', 'CEPAT & STABIL'],
        sub: 'Solusi internet kencang dan praktis untuk belajar, kerja, gaming, maupun hiburan. Beli voucher resmi langsung di sini.',
        highlights: ['Koneksi Stabil', 'Tinggal Konek & Login', 'Mitra Resmi Terdaftar'],
        panelTitle: 'PRODUK & LAYANAN INTERNET TERSEDIA',
        panelSub: 'Cepat • Praktis • Siap Pakai',
        cols: 2,
        cards: [
            {
                icon: 'wifi',
                badge: 'PEMAKAIAN RINGAN',
                accent: 'purple',
                title: 'Voucher WiFi Jam-an & Harian',
                desc: 'Solusi hemat untuk akses internet sesaat: tugas sekolah, chat, sosial media, hingga gaming.',
            },
            {
                icon: 'clock',
                badge: 'MASA AKTIF PANJANG',
                accent: 'indigo',
                title: 'Voucher Mingguan & Bulanan',
                desc: 'Pilihan paket durasi panjang yang nyaman untuk pemakaian rutin setiap hari tanpa sering isi ulang.',
            },
            {
                icon: 'bolt',
                badge: 'MUDAH DIGUNAKAN',
                accent: 'amber',
                title: 'Koneksi Cepat & Tinggal Login',
                desc: 'Tanpa instalasi rumit: cukup sambungkan ke WiFi hotspot, masukkan kode voucher, langsung online.',
            },
            {
                icon: 'fiber',
                badge: 'PASANG & AFFILIATE',
                accent: 'emerald',
                title: 'Pasang WiFi Rumah & Daftar Jadi Sales Affiliate',
                desc: 'Daftar pasang baru WiFi fiber rumah unlimited maupun daftar jadi Sales Affiliate di konter kami.',
            },
        ],
    };
}

/**
 * Gambar ulang desain background ungu-putih resmi secara 100% vektor presisi (kurva Bezier & gradien murni)
 * mengikuti komposisi & warna asli tanpa blur/artefak JPEG sedikit pun, bahkan pada cetak 9000 x 3000 px.
 */
function drawCrispVectorBackground(ctx, W, H) {
    // 1. Base Royal Purple Vertical Gradient (#4c0380 -> #6903a5 -> #8403d1)
    const base = ctx.createLinearGradient(0, 0, 0, H);
    base.addColorStop(0, '#4c0380');
    base.addColorStop(0.48, '#6603a1');
    base.addColorStop(0.85, '#7e06cc');
    base.addColorStop(1, '#8c0de0');
    ctx.fillStyle = base;
    ctx.fillRect(0, 0, W, H);

    // Subtle luminous radial center-bottom glow matching #8403d1
    const radGlow = ctx.createRadialGradient(W * 0.50, H * 0.78, W * 0.03, W * 0.50, H * 0.72, W * 0.50);
    radGlow.addColorStop(0, 'rgba(176, 52, 255, 0.58)');
    radGlow.addColorStop(0.55, 'rgba(132, 3, 209, 0.22)');
    radGlow.addColorStop(1, 'rgba(60, 2, 100, 0)');
    ctx.fillStyle = radGlow;
    ctx.fillRect(0, 0, W, H);

    // Soft side depth vignette
    const sideVignette = ctx.createRadialGradient(W * 0.50, H * 0.45, W * 0.26, W * 0.50, H * 0.48, W * 0.68);
    sideVignette.addColorStop(0, 'rgba(0, 0, 0, 0)');
    sideVignette.addColorStop(1, 'rgba(34, 2, 62, 0.48)');
    ctx.fillStyle = sideVignette;
    ctx.fillRect(0, 0, W, H);

    // 2. Top-Left Layered Glossy Purple Ribbons (tucked gracefully in corner so white logo keeps crisp contrast)
    ctx.save();
    // Outer translucent magenta-violet swoosh
    ctx.beginPath();
    ctx.moveTo(0, 0);
    ctx.lineTo(W * 0.135, 0);
    ctx.bezierCurveTo(W * 0.085, H * 0.12, W * 0.040, H * 0.28, 0, H * 0.44);
    ctx.closePath();
    const tl1 = ctx.createLinearGradient(0, H * 0.44, W * 0.135, 0);
    tl1.addColorStop(0, 'rgba(139, 23, 240, 0.55)');
    tl1.addColorStop(0.7, 'rgba(168, 85, 247, 0.42)');
    tl1.addColorStop(1, 'rgba(192, 132, 252, 0.35)');
    ctx.fillStyle = tl1;
    ctx.fill();

    // Inner bright violet ribbon wave
    ctx.beginPath();
    ctx.moveTo(0, 0);
    ctx.lineTo(W * 0.102, 0);
    ctx.bezierCurveTo(W * 0.065, H * 0.10, W * 0.028, H * 0.23, 0, H * 0.35);
    ctx.closePath();
    const tl2 = ctx.createLinearGradient(0, H * 0.35, W * 0.102, 0);
    tl2.addColorStop(0, '#580ba6');
    tl2.addColorStop(0.6, '#8b17f0');
    tl2.addColorStop(1, '#c084fc');
    ctx.fillStyle = tl2;
    ctx.fill();

    // Deep purple core corner
    ctx.beginPath();
    ctx.moveTo(0, 0);
    ctx.lineTo(W * 0.072, 0);
    ctx.bezierCurveTo(W * 0.044, H * 0.08, W * 0.020, H * 0.17, 0, H * 0.25);
    ctx.closePath();
    const tl3 = ctx.createLinearGradient(0, 0, W * 0.072, H * 0.25);
    tl3.addColorStop(0, '#360361');
    tl3.addColorStop(1, '#6d0fd6');
    ctx.fillStyle = tl3;
    ctx.fill();

    // Crisp fine specular gloss curves (subdued alpha behind logo for clean readability)
    ctx.strokeStyle = 'rgba(233, 213, 255, 0.48)';
    ctx.lineWidth = 3;
    ctx.beginPath();
    ctx.moveTo(0, H * 0.348);
    ctx.bezierCurveTo(W * 0.027, H * 0.228, W * 0.063, H * 0.098, W * 0.100, 0);
    ctx.stroke();

    ctx.strokeStyle = 'rgba(233, 213, 255, 0.36)';
    ctx.lineWidth = 2.5;
    ctx.beginPath();
    ctx.moveTo(0, H * 0.185);
    ctx.bezierCurveTo(W * 0.016, H * 0.110, W * 0.036, H * 0.048, W * 0.058, 0);
    ctx.stroke();
    ctx.restore();

    // 3. Top-Right Sharp Diagonal Parallel Stripes (starting ~89% W, fading cleanly)
    ctx.save();
    ctx.beginPath();
    ctx.moveTo(W * 0.87, 0);
    ctx.lineTo(W, 0);
    ctx.lineTo(W, H * 0.40);
    ctx.closePath();
    ctx.clip();

    const stripeGrad = ctx.createLinearGradient(W * 0.88, H * 0.10, W, H * 0.28);
    stripeGrad.addColorStop(0, 'rgba(216, 180, 254, 0.0)');
    stripeGrad.addColorStop(0.35, 'rgba(216, 180, 254, 0.26)');
    stripeGrad.addColorStop(1, 'rgba(233, 213, 255, 0.42)');
    ctx.strokeStyle = stripeGrad;
    ctx.lineWidth = 4.5;
    for (let i = 0; i < 22; i++) {
        const sx = W * 0.88 + i * 26;
        ctx.beginPath();
        ctx.moveTo(sx, -20);
        ctx.lineTo(sx + H * 0.46, H * 0.46);
        ctx.stroke();
    }
    ctx.restore();

    // 4. Bottom Sweeping Double Purple Swooshes + Pearl-White Wave
    // 4A. Right-side sweeping purple highlight ribbon (visible at x=65%..100%, y=53%..85%)
    ctx.save();
    ctx.beginPath();
    ctx.moveTo(W * 0.62, H);
    ctx.bezierCurveTo(W * 0.78, H * 0.90, W * 0.90, H * 0.74, W, H * 0.53);
    ctx.lineTo(W, H);
    ctx.closePath();
    const brSwoosh = ctx.createLinearGradient(W * 0.68, H * 0.95, W, H * 0.55);
    brSwoosh.addColorStop(0, 'rgba(139, 23, 240, 0.0)');
    brSwoosh.addColorStop(0.45, 'rgba(155, 45, 255, 0.68)');
    brSwoosh.addColorStop(1, 'rgba(192, 132, 252, 0.85)');
    ctx.fillStyle = brSwoosh;
    ctx.fill();
    ctx.restore();

    // 4B. Left-side sweeping lavender accent ribbon above left wave (y=71% -> 94%)
    ctx.save();
    ctx.beginPath();
    ctx.moveTo(0, H * 0.72);
    ctx.bezierCurveTo(W * 0.14, H * 0.89, W * 0.28, H * 0.96, W * 0.45, H * 0.985);
    ctx.lineTo(0, H);
    ctx.closePath();
    const blSwoosh = ctx.createLinearGradient(0, H * 0.72, W * 0.35, H * 0.98);
    blSwoosh.addColorStop(0, 'rgba(216, 180, 254, 0.72)');
    blSwoosh.addColorStop(0.6, 'rgba(168, 85, 247, 0.45)');
    blSwoosh.addColorStop(1, 'rgba(139, 23, 240, 0)');
    ctx.fillStyle = blSwoosh;
    ctx.fill();
    ctx.restore();

    // 4C. Double luminous accent crest lines right behind the bottom white wave
    ctx.save();
    ctx.beginPath();
    ctx.moveTo(0, H * 0.815);
    ctx.bezierCurveTo(W * 0.22, H * 0.975, W * 0.70, H * 0.995, W, H * 0.645);
    ctx.lineTo(W, H * 0.695);
    ctx.bezierCurveTo(W * 0.70, H * 1.00, W * 0.22, H * 0.985, 0, H * 0.850);
    ctx.closePath();
    const ribbonBand = ctx.createLinearGradient(0, H * 0.85, W, H * 0.70);
    ribbonBand.addColorStop(0, '#f3e8ff');
    ribbonBand.addColorStop(0.32, '#c084fc');
    ribbonBand.addColorStop(0.68, '#9333ea');
    ribbonBand.addColorStop(1, '#ffffff');
    ctx.fillStyle = ribbonBand;
    ctx.fill();
    ctx.restore();

    // 4D. Crisp Main Pearl-White Sweeping Bottom Wave
    ctx.save();
    ctx.beginPath();
    ctx.moveTo(0, H * 0.840);
    ctx.bezierCurveTo(W * 0.24, H * 0.992, W * 0.69, H * 0.998, W, H * 0.685);
    ctx.lineTo(W, H);
    ctx.lineTo(0, H);
    ctx.closePath();
    const whiteWave = ctx.createLinearGradient(0, H * 0.70, 0, H);
    whiteWave.addColorStop(0, '#ffffff');
    whiteWave.addColorStop(0.65, '#f6effe');
    whiteWave.addColorStop(1, '#decbfc');
    ctx.fillStyle = whiteWave;
    ctx.fill();

    // Subtle crisp purple accent curve inside the right white corner matching original split wave
    ctx.beginPath();
    ctx.moveTo(W * 0.64, H);
    ctx.bezierCurveTo(W * 0.80, H * 0.92, W * 0.91, H * 0.82, W, H * 0.745);
    ctx.lineTo(W, H * 0.775);
    ctx.bezierCurveTo(W * 0.91, H * 0.845, W * 0.80, H * 0.935, W * 0.67, H);
    ctx.closePath();
    const innerSplit = ctx.createLinearGradient(W * 0.68, H, W, H * 0.75);
    innerSplit.addColorStop(0, 'rgba(139, 23, 240, 0.20)');
    innerSplit.addColorStop(1, '#7e12df');
    ctx.fillStyle = innerSplit;
    ctx.fill();
    ctx.restore();
}

function iconCheck(ctx, cx, cy, r, bg, fg) {
    ctx.beginPath();
    ctx.arc(cx, cy, r, 0, Math.PI * 2);
    ctx.fillStyle = bg;
    ctx.fill();
    ctx.strokeStyle = fg;
    ctx.lineWidth = r * 0.28;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.beginPath();
    ctx.moveTo(cx - r * 0.42, cy + r * 0.02);
    ctx.lineTo(cx - r * 0.1, cy + r * 0.34);
    ctx.lineTo(cx + r * 0.45, cy - r * 0.32);
    ctx.stroke();
}

function iconPhone(ctx, cx, cy, r) {
    ctx.beginPath();
    ctx.arc(cx, cy, r, 0, Math.PI * 2);
    ctx.fillStyle = '#16a34a';
    ctx.fill();
    ctx.strokeStyle = 'rgba(255,255,255,0.45)';
    ctx.lineWidth = 3;
    ctx.stroke();

    ctx.save();
    ctx.translate(cx, cy);
    ctx.scale(r / 24, r / 24);
    ctx.fillStyle = '#ffffff';
    ctx.beginPath();
    ctx.moveTo(-7, -9);
    ctx.quadraticCurveTo(-10, -9, -10, -6);
    ctx.quadraticCurveTo(-10, 6, 6, 10);
    ctx.quadraticCurveTo(9, 10, 9, 7);
    ctx.lineTo(9, 3);
    ctx.quadraticCurveTo(9, 1, 6, 1);
    ctx.lineTo(3, 1);
    ctx.quadraticCurveTo(1, 1, 0, 3);
    ctx.quadraticCurveTo(-3, 2, -4, -1);
    ctx.quadraticCurveTo(-2, -2, -2, -4);
    ctx.lineTo(-2, -7);
    ctx.quadraticCurveTo(-2, -9, -4, -9);
    ctx.closePath();
    ctx.fill();
    ctx.restore();
}

const ACCENT_MAP = {
    purple: { bar1: '#7c3aed', bar2: '#a855f7', bg: '#f3e8ff', fg: '#6d28d9', pillBg: '#f3e8ff', pillFg: '#5b21b6' },
    indigo: { bar1: '#4338ca', bar2: '#6366f1', bg: '#e0e7ff', fg: '#4338ca', pillBg: '#e0e7ff', pillFg: '#3730a3' },
    amber: { bar1: '#d97706', bar2: '#f59e0b', bg: '#fef3c7', fg: '#b45309', pillBg: '#fef3c7', pillFg: '#92400e' },
    emerald: { bar1: '#059669', bar2: '#10b981', bg: '#d1fae5', fg: '#047857', pillBg: '#dcfce7', pillFg: '#166534' },
    fuchsia: { bar1: '#a21caf', bar2: '#d946ef', bg: '#fae8ff', fg: '#a21caf', pillBg: '#fae8ff', pillFg: '#86198f' },
    sky: { bar1: '#0284c7', bar2: '#38bdf8', bg: '#e0f2fe', fg: '#0369a1', pillBg: '#e0f2fe', pillFg: '#075985' },
};

function drawServiceIcon(ctx, kind, cx, cy, r, accent) {
    const pal = ACCENT_MAP[accent] || ACCENT_MAP.purple;
    ctx.beginPath();
    ctx.arc(cx, cy, r, 0, Math.PI * 2);
    ctx.fillStyle = pal.bg;
    ctx.fill();

    ctx.save();
    ctx.translate(cx, cy);
    ctx.strokeStyle = pal.fg;
    ctx.fillStyle = pal.fg;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    const s = r * 0.56;
    ctx.lineWidth = Math.max(2.5, r * 0.13);

    if (kind === 'wifi') {
        [0.95, 0.62, 0.28].forEach((k) => {
            ctx.beginPath();
            ctx.arc(0, s * 0.42, s * k * 0.92, Math.PI * 1.22, Math.PI * 1.78);
            ctx.stroke();
        });
        ctx.beginPath();
        ctx.arc(0, s * 0.44, s * 0.11, 0, Math.PI * 2);
        ctx.fill();
    } else if (kind === 'receipt') {
        rr(ctx, -s * 0.55, -s * 0.72, s * 1.1, s * 1.44, s * 0.16);
        ctx.stroke();
        ctx.beginPath();
        ctx.moveTo(-s * 0.28, -s * 0.26);
        ctx.lineTo(s * 0.28, -s * 0.26);
        ctx.moveTo(-s * 0.28, s * 0.08);
        ctx.lineTo(s * 0.28, s * 0.08);
        ctx.moveTo(-s * 0.28, s * 0.42);
        ctx.lineTo(s * 0.1, s * 0.42);
        ctx.stroke();
    } else if (kind === 'bolt') {
        ctx.beginPath();
        ctx.moveTo(s * 0.12, -s * 0.78);
        ctx.lineTo(-s * 0.46, s * 0.08);
        ctx.lineTo(-s * 0.02, s * 0.08);
        ctx.lineTo(-s * 0.14, s * 0.78);
        ctx.lineTo(s * 0.48, -s * 0.08);
        ctx.lineTo(s * 0.04, -s * 0.08);
        ctx.closePath();
        ctx.fill();
    } else if (kind === 'fiber') {
        // House + signal roof
        ctx.beginPath();
        ctx.moveTo(-s * 0.72, -s * 0.04);
        ctx.lineTo(0, -s * 0.70);
        ctx.lineTo(s * 0.72, -s * 0.04);
        ctx.stroke();
        rr(ctx, -s * 0.48, -s * 0.08, s * 0.96, s * 0.76, s * 0.10);
        ctx.stroke();
        ctx.beginPath();
        ctx.arc(0, s * 0.36, s * 0.14, 0, Math.PI * 2);
        ctx.fill();
    } else if (kind === 'network') {
        // Connected partner nodes
        ctx.beginPath();
        ctx.arc(0, -s * 0.42, s * 0.24, 0, Math.PI * 2);
        ctx.fill();
        ctx.beginPath();
        ctx.arc(-s * 0.50, s * 0.44, s * 0.20, 0, Math.PI * 2);
        ctx.arc(s * 0.50, s * 0.44, s * 0.20, 0, Math.PI * 2);
        ctx.fill();
        ctx.beginPath();
        ctx.moveTo(0, -s * 0.22);
        ctx.lineTo(-s * 0.42, s * 0.30);
        ctx.moveTo(0, -s * 0.22);
        ctx.lineTo(s * 0.42, s * 0.30);
        ctx.moveTo(-s * 0.34, s * 0.44);
        ctx.lineTo(s * 0.34, s * 0.44);
        ctx.stroke();
    } else if (kind === 'clock') {
        ctx.beginPath();
        ctx.arc(0, 0, s * 0.72, 0, Math.PI * 2);
        ctx.stroke();
        ctx.beginPath();
        ctx.moveTo(0, -s * 0.42);
        ctx.lineTo(0, 0);
        ctx.lineTo(s * 0.34, s * 0.22);
        ctx.stroke();
    } else {
        // Shield with check
        ctx.beginPath();
        ctx.moveTo(0, -s * 0.76);
        ctx.lineTo(s * 0.62, -s * 0.48);
        ctx.quadraticCurveTo(s * 0.62, s * 0.32, 0, s * 0.78);
        ctx.quadraticCurveTo(-s * 0.62, s * 0.32, -s * 0.62, -s * 0.48);
        ctx.closePath();
        ctx.stroke();
        ctx.beginPath();
        ctx.moveTo(-s * 0.26, s * 0.02);
        ctx.lineTo(-s * 0.05, s * 0.24);
        ctx.lineTo(s * 0.30, -s * 0.20);
        ctx.stroke();
    }
    ctx.restore();
}

export async function renderPartnerPromoBanner(credential, scale = 1, customAssets = {}) {
    const W = BANNER_BASE_W;
    const H = BANNER_BASE_H;
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(W * scale);
    canvas.height = Math.round(H * scale);
    const ctx = canvas.getContext('2d');
    if (!ctx || !credential) return canvas;

    ctx.setTransform(scale, 0, 0, scale, 0, 0);
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = 'high';
    ctx.textBaseline = 'alphabetic';

    const company = credential.company || {};
    const showcase = resolveBannerShowcase(credential);

    const [logoImg, qrUrl] = await Promise.all([
        loadImage(customAssets.logoSrc || company.logo_url || '/images/logo-viruzs-app.png'),
        generateQrDataUrl(credential.verify_url, Math.min(1000, Math.round(240 * Math.max(1, scale)))),
    ]);
    const qrImg = await loadImage(qrUrl);

    drawCrispVectorBackground(ctx, W, H);

    const M = 115;

    /* ── 1. HEADER BAR: LOGO PUTIH TANPA KOTAK + IDENTITAS KONTER + QR ── */
    const headerY = 58;
    let badgeX = M + 480;

    if (logoImg) {
        const maxLogoH = 116;
        const maxLogoW = 540;
        const ls = Math.min(maxLogoW / logoImg.width, maxLogoH / logoImg.height);
        const lw = logoImg.width * ls;
        const lh = logoImg.height * ls;
        const logoSupersample = Math.max(2, scale);
        const whiteLogo = tintLogoWhite(logoImg, lw * logoSupersample, lh * logoSupersample);

        ctx.save();
        ctx.shadowColor = 'rgba(12, 1, 30, 0.45)';
        ctx.shadowBlur = 22;
        ctx.shadowOffsetY = 6;
        ctx.drawImage(whiteLogo, M, headerY + (128 - lh) / 2, lw, lh);
        ctx.restore();

        badgeX = M + lw + 42;
    } else {
        ctx.save();
        ctx.font = `900 72px ${FONT}`;
        ctx.fillStyle = '#ffffff';
        ctx.shadowColor = 'rgba(12, 1, 30, 0.45)';
        ctx.shadowBlur = 18;
        ctx.fillText((company.name || 'VIRUZS').toUpperCase(), M, headerY + 88);
        const tw = ctx.measureText((company.name || 'VIRUZS').toUpperCase()).width;
        ctx.restore();
        badgeX = M + tw + 42;
    }

    // Subtle vertical divider between white logo and tier badge
    ctx.strokeStyle = 'rgba(255, 255, 255, 0.28)';
    ctx.lineWidth = 3;
    ctx.beginPath();
    ctx.moveTo(badgeX - 20, headerY + 18);
    ctx.lineTo(badgeX - 20, headerY + 112);
    ctx.stroke();

    // Gold Tier Pill + Authorized subtitle
    const tierText = `MITRA RESMI • ${String(credential.partner_label || 'Mitra').toUpperCase()}`;
    ctx.font = `900 28px ${FONT}`;
    const tierW = Math.min(720, ctx.measureText(tierText).width + 78);
    rr(ctx, badgeX, headerY + 16, tierW, 54, 27);
    const tg = ctx.createLinearGradient(badgeX, 0, badgeX + tierW, 0);
    tg.addColorStop(0, '#fef08a');
    tg.addColorStop(1, '#f59e0b');
    ctx.fillStyle = tg;
    ctx.fill();
    iconCheck(ctx, badgeX + 28, headerY + 43, 16, C.ink, C.gold);
    ctx.fillStyle = C.ink;
    ctx.fillText(truncate(ctx, tierText, tierW - 76), badgeX + 54, headerY + 53);

    ctx.font = `700 26px ${FONT}`;
    ctx.fillStyle = 'rgba(255, 255, 255, 0.90)';
    ctx.fillText(
        truncate(ctx, `Authorized Partner • ${company.name || 'PT VIRUZS GLOBAL CONNECTION'}`, 820),
        badgeX + 4,
        headerY + 106
    );

    // Top-right QR Card
    const qrBoxSize = 166;
    const qrCardW = 194;
    const qrCardH = 210;
    const qrCardX = W - M - qrCardW;
    const qrCardY = 48;
    ctx.save();
    ctx.shadowColor = 'rgba(18, 2, 42, 0.42)';
    ctx.shadowBlur = 26;
    rr(ctx, qrCardX, qrCardY, qrCardW, qrCardH, 24);
    ctx.fillStyle = '#ffffff';
    ctx.fill();
    ctx.restore();
    if (qrImg) {
        ctx.save();
        ctx.imageSmoothingEnabled = false;
        ctx.drawImage(qrImg, qrCardX + (qrCardW - qrBoxSize) / 2, qrCardY + 12, qrBoxSize, qrBoxSize);
        ctx.restore();
    }
    const qrLabel = 'SCAN CEK MITRA';
    fitText(ctx, qrLabel, qrCardW - 24, 900, 16, 11);
    ctx.fillStyle = C.royal;
    ctx.textAlign = 'center';
    ctx.fillText(qrLabel, qrCardX + qrCardW / 2, qrCardY + qrCardH - 14);
    ctx.textAlign = 'left';

    // Top-right Outlet Name & Partner ID
    const idRight = qrCardX - 42;
    const maxOutletW = Math.max(460, idRight - (badgeX + 740) + 120);
    const outletName = String(credential.outlet_name || credential.full_name || 'KONTER MITRA').toUpperCase();
    ctx.textAlign = 'right';
    ctx.font = `800 24px ${FONT}`;
    ctx.fillStyle = '#ddd6fe';
    ctx.fillText('NAMA KONTER / LOKET RESMI', idRight, 84);

    const oSize = fitText(ctx, outletName, Math.min(1150, maxOutletW), 900, 82, 42);
    ctx.fillStyle = '#ffffff';
    ctx.fillText(truncate(ctx, outletName, 1150), idRight, 84 + oSize * 0.94);

    const subIdY = 84 + oSize * 0.94 + 38;
    ctx.font = `800 25px ${FONT_MONO}`;
    ctx.fillStyle = C.gold;
    const metaRight = `ID: ${credential.partner_code || '-'}   •   No. SK: ${credential.letter_number || '-'}`;
    ctx.fillText(truncate(ctx, metaRight, 1150), idRight, subIdY);
    ctx.textAlign = 'left';

    // Subtle luminous hairline under header
    const hLineGrad = ctx.createLinearGradient(M, 0, qrCardX - 40, 0);
    hLineGrad.addColorStop(0, 'rgba(255, 255, 255, 0.28)');
    hLineGrad.addColorStop(0.5, 'rgba(253, 224, 71, 0.32)');
    hLineGrad.addColorStop(1, 'rgba(255, 255, 255, 0.08)');
    ctx.strokeStyle = hLineGrad;
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.moveTo(M, 240);
    ctx.lineTo(qrCardX - 42, 240);
    ctx.stroke();

    /* ── 2. LEFT COLUMN: HERO COPY, TRUST PILLARS & KONTAK ── */
    const leftX = M;
    const leftW = 1280;
    let y = 282;

    // Eyebrow pill
    ctx.font = `900 28px ${FONT}`;
    const ebW = Math.min(leftW, ctx.measureText(showcase.eyebrow).width + 58);
    rr(ctx, leftX, y, ebW, 52, 26);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.14)';
    ctx.fill();
    ctx.strokeStyle = 'rgba(253, 224, 71, 0.55)';
    ctx.lineWidth = 2;
    ctx.stroke();
    ctx.fillStyle = '#fde047';
    ctx.fillText(truncate(ctx, showcase.eyebrow, ebW - 48), leftX + 29, y + 36);
    y += 76;

    // Hero 2-Line Headline
    const hSize = Math.min(
        fitText(ctx, showcase.headline[0], leftW, 900, 114, 62),
        fitText(ctx, showcase.headline[1], leftW, 900, 114, 62)
    );
    ctx.font = `900 ${hSize}px ${FONT}`;
    ctx.save();
    ctx.shadowColor = 'rgba(12, 1, 30, 0.45)';
    ctx.shadowBlur = 22;
    ctx.fillStyle = '#ffffff';
    ctx.fillText(showcase.headline[0], leftX, y + hSize * 0.90);
    const hg = ctx.createLinearGradient(leftX, 0, leftX + leftW, 0);
    hg.addColorStop(0, '#fef08a');
    hg.addColorStop(1, '#f59e0b');
    ctx.fillStyle = hg;
    ctx.fillText(showcase.headline[1], leftX, y + hSize * 0.90 + hSize * 1.05);
    ctx.restore();
    y += hSize * 2.02 + 24;

    // Subtitle (2 lines max)
    ctx.font = `600 30px ${FONT}`;
    ctx.fillStyle = 'rgba(255, 255, 255, 0.92)';
    const subLines = wrap(ctx, showcase.sub, leftW - 20, 2);
    subLines.forEach((line, i) => ctx.fillText(line, leftX, y + 30 + i * 42));
    y += subLines.length * 42 + 34;

    // Clean Trust Pillar Pills (no product/price duplication)
    let cx = leftX;
    let cy = y;
    ctx.font = `800 25px ${FONT}`;
    showcase.highlights.forEach((item) => {
        const w = ctx.measureText(item).width + 78;
        if (cx + w > leftX + leftW) {
            cx = leftX;
            cy += 64;
        }
        rr(ctx, cx, cy, w, 52, 26);
        ctx.fillStyle = 'rgba(255, 255, 255, 0.14)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(255, 255, 255, 0.30)';
        ctx.lineWidth = 1.5;
        ctx.stroke();
        iconCheck(ctx, cx + 27, cy + 26, 15, '#22c55e', '#ffffff');
        ctx.fillStyle = '#ffffff';
        ctx.fillText(item, cx + 52, cy + 35);
        cx += w + 14;
    });
    y = cy + 52 + 36;

    // Elevated WhatsApp & Outlet Location Card
    const phone = String(credential.phone || '-');
    const contactH = 132;
    const contactY = Math.min(Math.max(y, 845), 875);
    ctx.save();
    ctx.shadowColor = 'rgba(12, 1, 30, 0.42)';
    ctx.shadowBlur = 28;
    rr(ctx, leftX, contactY, leftW, contactH, 30);
    const cg = ctx.createLinearGradient(leftX, contactY, leftX + leftW, contactY + contactH);
    cg.addColorStop(0, 'rgba(28, 5, 62, 0.78)');
    cg.addColorStop(1, 'rgba(59, 7, 100, 0.62)');
    ctx.fillStyle = cg;
    ctx.fill();
    ctx.restore();

    rr(ctx, leftX, contactY, leftW, contactH, 30);
    ctx.strokeStyle = 'rgba(233, 213, 255, 0.36)';
    ctx.lineWidth = 2;
    ctx.stroke();

    iconPhone(ctx, leftX + 64, contactY + contactH / 2, 38);
    ctx.font = `800 21px ${FONT}`;
    ctx.fillStyle = '#ddd6fe';
    ctx.fillText('HUBUNGI / WHATSAPP RESMI KONTER', leftX + 122, contactY + 44);

    ctx.font = `900 44px ${FONT}`;
    ctx.fillStyle = '#ffffff';
    ctx.fillText(phone, leftX + 122, contactY + 98);
    const phoneW = ctx.measureText(phone).width;

    const areaText = [credential.address, credential.area_name]
        .filter((v) => v && v !== '-' && v !== 'Wilayah Operasional Resmi')
        .join(' • ') || credential.area_name || 'Wilayah Layanan Resmi';
    const addrX = leftX + 122 + phoneW + 36;
    const addrMaxW = leftX + leftW - addrX - 30;
    if (addrMaxW > 180) {
        ctx.font = `700 24px ${FONT}`;
        ctx.fillStyle = '#fde68a';
        ctx.fillText(truncate(ctx, `Lokasi: ${areaText}`, addrMaxW), addrX, contactY + 94);
    }

    /* ── 3. RIGHT COLUMN: ELEGANT PRICE-FREE SHOWCASE OF SERVICES & PRODUCTS ── */
    const rightX = 1480;
    const rightW = W - M - rightX; // 2005 px
    const topY = 278;
    const bottomY = 930; // aman di atas gelombang putih kanan bawah
    const totalH = bottomY - topY; // 652 px

    ctx.save();
    ctx.shadowColor = 'rgba(12, 1, 30, 0.38)';
    ctx.shadowBlur = 36;
    ctx.shadowOffsetY = 14;
    rr(ctx, rightX, topY, rightW, totalH, 34);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.11)';
    ctx.fill();
    ctx.restore();
    rr(ctx, rightX, topY, rightW, totalH, 34);
    ctx.strokeStyle = 'rgba(255, 255, 255, 0.30)';
    ctx.lineWidth = 2;
    ctx.stroke();

    // Panel Header
    ctx.font = `900 34px ${FONT}`;
    ctx.fillStyle = '#ffffff';
    ctx.fillText(showcase.panelTitle, rightX + 38, topY + 58);

    const pillRightText = showcase.panelSub;
    ctx.font = `800 21px ${FONT}`;
    const prW = ctx.measureText(pillRightText).width + 40;
    rr(ctx, rightX + rightW - prW - 36, topY + 26, prW, 42, 21);
    ctx.fillStyle = 'rgba(253, 224, 71, 0.18)';
    ctx.fill();
    ctx.strokeStyle = 'rgba(253, 224, 71, 0.50)';
    ctx.lineWidth = 1.5;
    ctx.stroke();
    ctx.textAlign = 'center';
    ctx.fillStyle = '#fde047';
    ctx.fillText(pillRightText, rightX + rightW - prW / 2 - 36, topY + 54);
    ctx.textAlign = 'left';

    // Cards Grid (2x2 for 4 cards or 3x2 for 6 cards)
    const cards = showcase.cards;
    const cols = showcase.cols || 2;
    const rows = Math.ceil(cards.length / cols);
    const gx = 20;
    const gy = 20;
    const areaX = rightX + 34;
    const areaY = topY + 86;
    const areaW = rightW - 68;
    const areaH = totalH - 86 - 30;
    const cw = (areaW - gx * (cols - 1)) / cols;
    const ch = (areaH - gy * (rows - 1)) / rows;

    cards.forEach((card, i) => {
        const col = i % cols;
        const row = Math.floor(i / cols);
        const x = areaX + col * (cw + gx);
        const yy = areaY + row * (ch + gy);
        const pal = ACCENT_MAP[card.accent] || ACCENT_MAP.purple;

        ctx.save();
        ctx.shadowColor = 'rgba(18, 2, 42, 0.22)';
        ctx.shadowBlur = 18;
        ctx.shadowOffsetY = 6;
        rr(ctx, x, yy, cw, ch, 26);
        ctx.fillStyle = '#ffffff';
        ctx.fill();
        ctx.restore();

        // Top subtle colored accent bar
        ctx.save();
        rr(ctx, x, yy, cw, ch, 26);
        ctx.clip();
        const barG = ctx.createLinearGradient(x, yy, x + cw, yy);
        barG.addColorStop(0, pal.bar1);
        barG.addColorStop(1, pal.bar2);
        ctx.fillStyle = barG;
        ctx.fillRect(x, yy, cw, 9);
        ctx.restore();

        const isCompact = cols === 3;
        const pad = isCompact ? 26 : 32;
        const iconR = isCompact ? 34 : 40;
        const iconCx = x + pad + iconR;
        const iconCy = yy + 22 + pad / 2 + iconR;

        drawServiceIcon(ctx, card.icon, iconCx, iconCy, iconR, card.accent);

        // Top-right badge pill inside card
        ctx.font = `900 ${isCompact ? 16 : 18}px ${FONT}`;
        const bW = Math.min(cw - iconR * 2 - pad * 2 - 14, ctx.measureText(card.badge).width + 28);
        const bx = x + cw - pad - bW;
        const by = iconCy - (isCompact ? 16 : 18);
        const bh = isCompact ? 32 : 36;
        rr(ctx, bx, by, bW, bh, bh / 2);
        ctx.fillStyle = pal.pillBg;
        ctx.fill();
        ctx.textAlign = 'center';
        ctx.fillStyle = pal.pillFg;
        ctx.fillText(truncate(ctx, card.badge, bW - 14), bx + bW / 2, by + bh * 0.68);
        ctx.textAlign = 'left';

        // Card Title
        const titleY = iconCy + iconR + (isCompact ? 42 : 46);
        const tSize = fitText(ctx, card.title, cw - pad * 2, 900, isCompact ? 31 : 36, 20);
        ctx.fillStyle = C.ink;
        ctx.fillText(truncate(ctx, card.title, cw - pad * 2), x + pad, titleY);

        // Card Description (2 clean lines)
        const dSize = isCompact ? 21 : 24;
        ctx.font = `600 ${dSize}px ${FONT}`;
        ctx.fillStyle = C.mutedInk;
        const dLines = wrap(ctx, card.desc, cw - pad * 2, 2);
        dLines.forEach((dl, di) => {
            ctx.fillText(dl, x + pad, titleY + (isCompact ? 34 : 38) + di * (isCompact ? 29 : 33));
        });
    });

    /* ── 4. BOTTOM CORPORATE VERIFICATION RIBBON ── */
    const footerText = [
        company.name || 'PT VIRUZS GLOBAL CONNECTION',
        company.phone ? `Hotline ${company.phone}` : null,
        company.website || null,
        'Scan QR di kanan atas untuk verifikasi keaslian Mitra Resmi',
    ].filter(Boolean).join('   •   ');

    ctx.font = `800 25px ${FONT}`;
    const footW = Math.min(W - 440, ctx.measureText(footerText).width + 96);
    const footX = (W - footW) / 2;
    const footY = H - 84;
    ctx.save();
    ctx.shadowColor = 'rgba(24, 3, 52, 0.24)';
    ctx.shadowBlur = 18;
    rr(ctx, footX, footY, footW, 52, 26);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.96)';
    ctx.fill();
    ctx.restore();
    rr(ctx, footX, footY, footW, 52, 26);
    ctx.strokeStyle = 'rgba(124, 58, 237, 0.28)';
    ctx.lineWidth = 2;
    ctx.stroke();

    ctx.textAlign = 'center';
    ctx.fillStyle = C.royal;
    ctx.fillText(truncate(ctx, footerText, footW - 48), W / 2, footY + 35);
    ctx.textAlign = 'left';

    return canvas;
}

export async function downloadPartnerPromoBanner(credential, scale = BANNER_PRINT_SCALE, format = 'image/jpeg') {
    if (!credential) return;
    const canvas = await renderPartnerPromoBanner(credential, scale);
    const slug = String(credential.outlet_name || credential.full_name || 'mitra')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

    const ext = format === 'image/png' ? 'png' : 'jpg';
    const quality = format === 'image/png' ? undefined : 0.96;
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, format, quality));
    if (!blob) return;

    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `banner-toko-mitra-${slug || 'resmi'}-${canvas.width}x${canvas.height}.${ext}`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(() => URL.revokeObjectURL(url), 4000);
}
