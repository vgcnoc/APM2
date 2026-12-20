import QRCode from 'qrcode';

/**
 * Executive HD PNG ID Card Generator for Official Partners (Reseller / Biller / Master Biller).
 * Aspect ratio matches standard PVC ID Card (CR80 Portrait) at high resolution (1000 x 1560 px)
 * with embedded real scannable QR Code linking to the live public verification page.
 */

const CARD_PALETTES = {
    emerald: {
        primary: '#10b981',
        secondary: '#14b8a6',
        softBg: 'rgba(16, 185, 129, 0.16)',
        border: 'rgba(52, 211, 153, 0.55)',
        text: '#6ee7b7',
        pillBg: '#10b981',
        pillText: '#022c22',
    },
    sky: {
        primary: '#0ea5e9',
        secondary: '#38bdf8',
        softBg: 'rgba(14, 165, 233, 0.16)',
        border: 'rgba(56, 189, 248, 0.55)',
        text: '#7dd3fc',
        pillBg: '#38bdf8',
        pillText: '#082f49',
    },
    indigo: {
        primary: '#6366f1',
        secondary: '#8b5cf6',
        softBg: 'rgba(99, 102, 241, 0.18)',
        border: 'rgba(129, 140, 248, 0.55)',
        text: '#c7d2fe',
        pillBg: '#818cf8',
        pillText: '#1e1b4b',
    },
    amber: {
        primary: '#f59e0b',
        secondary: '#eab308',
        softBg: 'rgba(245, 158, 11, 0.18)',
        border: 'rgba(251, 191, 36, 0.6)',
        text: '#fde68a',
        pillBg: '#fbbf24',
        pillText: '#451a03',
    },
};

const FONT_SANS = 'Inter, "Segoe UI", system-ui, -apple-system, sans-serif';
const FONT_MONO = 'Consolas, "SFMono-Regular", ui-monospace, monospace';

function drawRoundedRect(ctx, x, y, w, h, r) {
    const radius = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + radius, y);
    ctx.arcTo(x + w, y, x + w, y + h, radius);
    ctx.arcTo(x + w, y + h, x, y + h, radius);
    ctx.arcTo(x, y + h, x, y, radius);
    ctx.arcTo(x, y, x + w, y, radius);
    ctx.closePath();
}

function wrapLines(ctx, text, maxWidth, maxLines = 2) {
    const words = String(text || '').trim().split(/\s+/).filter(Boolean);
    if (words.length === 0) return ['-'];
    const lines = [];
    let current = words[0];
    for (let i = 1; i < words.length; i++) {
        const test = `${current} ${words[i]}`;
        if (ctx.measureText(test).width <= maxWidth) {
            current = test;
        } else {
            lines.push(current);
            current = words[i];
            if (lines.length >= maxLines) break;
        }
    }
    if (lines.length < maxLines) lines.push(current);
    return lines;
}

function getInitials(name) {
    const parts = String(name || 'M').trim().split(/\s+/).filter(Boolean);
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
}

function loadImageSafe(src) {
    return new Promise((resolve) => {
        if (!src) return resolve(null);
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = src;
    });
}

export async function generateQrDataUrl(text, width = 220) {
    if (!text) return '';
    try {
        return await QRCode.toDataURL(text, {
            width,
            margin: 1,
            color: { dark: '#0f172a', light: '#ffffff' },
        });
    } catch (e) {
        return '';
    }
}

export async function downloadPartnerIdCardPng(credential) {
    if (!credential) return;
    const width = 1000;
    const height = 1560;
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const pal = CARD_PALETTES[credential.accent] || CARD_PALETTES.indigo;
    const company = credential.company || {};

    // Load QR code & optional company logo in parallel
    const [qrDataUrl, logoImg] = await Promise.all([
        generateQrDataUrl(credential.verify_url, 260),
        loadImageSafe(company.logo_url),
    ]);
    const qrImg = await loadImageSafe(qrDataUrl);

    // 1. Executive Dark Navy Background + Radial Glows
    const bg = ctx.createLinearGradient(0, 0, width, height);
    bg.addColorStop(0, '#070b1a');
    bg.addColorStop(0.48, '#0f172a');
    bg.addColorStop(1, '#111827');
    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, width, height);

    const g1 = ctx.createRadialGradient(width * 0.5, 120, 20, width * 0.5, 120, 560);
    g1.addColorStop(0, `${pal.primary}44`);
    g1.addColorStop(1, 'rgba(0,0,0,0)');
    ctx.fillStyle = g1;
    ctx.fillRect(0, 0, width, height);

    const g2 = ctx.createRadialGradient(width * 0.85, height - 200, 10, width * 0.85, height - 200, 440);
    g2.addColorStop(0, `${pal.secondary}2e`);
    g2.addColorStop(1, 'rgba(0,0,0,0)');
    ctx.fillStyle = g2;
    ctx.fillRect(0, 0, width, height);

    // Lanyard slot visual (top center subtle pill)
    drawRoundedRect(ctx, width / 2 - 64, 28, 128, 16, 8);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.14)';
    ctx.fill();

    // Outer luxury border frame
    drawRoundedRect(ctx, 32, 62, width - 64, height - 94, 42);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.03)';
    ctx.fill();
    ctx.strokeStyle = pal.border;
    ctx.lineWidth = 3;
    ctx.stroke();

    // Top Accent Header Ribbon inside frame
    ctx.save();
    drawRoundedRect(ctx, 32, 62, width - 64, 235, 42);
    ctx.clip();
    const headGrad = ctx.createLinearGradient(32, 62, width - 32, 297);
    headGrad.addColorStop(0, '#0f172a');
    headGrad.addColorStop(1, '#1e1b4b');
    ctx.fillStyle = headGrad;
    ctx.fillRect(32, 62, width - 64, 235);

    const topStripe = ctx.createLinearGradient(32, 62, width - 32, 62);
    topStripe.addColorStop(0, pal.primary);
    topStripe.addColorStop(0.5, '#ffffff');
    topStripe.addColorStop(1, pal.secondary);
    ctx.fillStyle = topStripe;
    ctx.fillRect(32, 62, width - 64, 10);
    ctx.restore();

    // Company Logo / Monogram + Company Name
    let headerTextX = 82;
    if (logoImg) {
        drawRoundedRect(ctx, 74, 106, 94, 94, 22);
        ctx.fillStyle = 'rgba(255,255,255,0.96)';
        ctx.fill();
        const scale = Math.min(76 / logoImg.width, 76 / logoImg.height);
        const lw = logoImg.width * scale;
        const lh = logoImg.height * scale;
        ctx.drawImage(logoImg, 74 + (94 - lw) / 2, 106 + (94 - lh) / 2, lw, lh);
        headerTextX = 188;
    } else {
        drawRoundedRect(ctx, 74, 106, 86, 86, 22);
        const mGrad = ctx.createLinearGradient(74, 106, 160, 192);
        mGrad.addColorStop(0, pal.primary);
        mGrad.addColorStop(1, pal.secondary);
        ctx.fillStyle = mGrad;
        ctx.fill();
        ctx.font = `900 32px ${FONT_SANS}`;
        ctx.fillStyle = '#020617';
        ctx.textAlign = 'center';
        ctx.fillText('VGC', 117, 160);
        ctx.textAlign = 'left';
        headerTextX = 180;
    }

    ctx.font = `800 18px ${FONT_SANS}`;
    ctx.fillStyle = pal.text;
    ctx.fillText('KARTU IDENTITAS MITRA RESMI', headerTextX, 134);

    ctx.font = `900 28px ${FONT_SANS}`;
    ctx.fillStyle = '#ffffff';
    const compLines = wrapLines(ctx, (company.name || 'PT. VIRUZS GLOBAL CONNECTION').toUpperCase(), width - headerTextX - 74, 2);
    compLines.forEach((line, idx) => {
        ctx.fillText(line, headerTextX, 170 + idx * 34);
    });

    // Verified Active Badge centered below header
    const statusText = credential.is_verified_active ? '✓ MITRA RESMI TERVERIFIKASI & AKTIF' : '✕ STATUS NONAKTIF';
    ctx.font = `800 19px ${FONT_SANS}`;
    const stW = ctx.measureText(statusText).width + 46;
    drawRoundedRect(ctx, (width - stW) / 2, 268, stW, 44, 22);
    ctx.fillStyle = credential.is_verified_active ? '#059669' : '#e11d48';
    ctx.fill();
    ctx.strokeStyle = 'rgba(255,255,255,0.45)';
    ctx.lineWidth = 2;
    ctx.stroke();
    ctx.fillStyle = '#ffffff';
    ctx.textAlign = 'center';
    ctx.fillText(statusText, width / 2, 297);

    // 2. Avatar Emblem + Partner Name + Outlet + Status Pill
    const avatarY = 415;
    ctx.beginPath();
    ctx.arc(width / 2, avatarY, 82, 0, Math.PI * 2);
    const avGrad = ctx.createLinearGradient(width / 2 - 82, avatarY - 82, width / 2 + 82, avatarY + 82);
    avGrad.addColorStop(0, pal.primary);
    avGrad.addColorStop(1, pal.secondary);
    ctx.fillStyle = avGrad;
    ctx.fill();
    ctx.lineWidth = 6;
    ctx.strokeStyle = 'rgba(255,255,255,0.22)';
    ctx.stroke();

    ctx.font = `900 56px ${FONT_SANS}`;
    ctx.fillStyle = '#020617';
    ctx.fillText(getInitials(credential.full_name), width / 2, avatarY + 20);

    // Full Name
    ctx.font = `900 40px ${FONT_SANS}`;
    ctx.fillStyle = '#ffffff';
    const nameLines = wrapLines(ctx, credential.full_name, width - 140, 2);
    let cy = 548;
    nameLines.forEach((nl, i) => {
        ctx.fillText(nl, width / 2, cy + i * 46);
    });
    cy += (nameLines.length - 1) * 46 + 38;

    // Outlet Name
    ctx.font = `700 23px ${FONT_SANS}`;
    ctx.fillStyle = '#cbd5e1';
    ctx.fillText(`Konter / Loket: ${credential.outlet_name}`, width / 2, cy);
    cy += 24;

    // Partner Tier Pill
    const tierLabel = String(credential.partner_label || 'Mitra Resmi').toUpperCase();
    ctx.font = `900 22px ${FONT_SANS}`;
    const tierW = Math.max(260, ctx.measureText(tierLabel).width + 64);
    drawRoundedRect(ctx, (width - tierW) / 2, cy, tierW, 50, 25);
    ctx.fillStyle = pal.pillBg;
    ctx.fill();
    ctx.fillStyle = pal.pillText;
    ctx.fillText(tierLabel, width / 2, cy + 33);
    ctx.textAlign = 'left';

    // 3. Structured Identity Info Box
    const infoY = cy + 76;
    const infoX = 74;
    const infoW = width - 148;
    const infoRows = [
        { label: 'ID REGISTRASI MITRA', value: credential.partner_code, mono: true },
        { label: 'NO. SURAT PENUNJUKAN', value: credential.letter_number, mono: true },
        { label: 'WILAYAH LAYANAN', value: credential.area_name, mono: false },
        { label: 'KONTAK WHATSAPP', value: credential.phone, mono: true },
        { label: 'TERDAFTAR SEJAK', value: credential.joined_date, mono: false },
    ];
    if (credential.referral_code) {
        infoRows.push({ label: 'KODE REFERRAL MASTER', value: credential.referral_code, mono: true });
    }

    const rowH = 54;
    const boxH = infoRows.length * rowH + 28;
    drawRoundedRect(ctx, infoX, infoY, infoW, boxH, 26);
    ctx.fillStyle = 'rgba(30, 41, 59, 0.78)';
    ctx.fill();
    ctx.strokeStyle = 'rgba(148, 163, 184, 0.25)';
    ctx.lineWidth = 2;
    ctx.stroke();

    infoRows.forEach((row, idx) => {
        const ry = infoY + 42 + idx * rowH;
        if (idx > 0) {
            ctx.beginPath();
            ctx.moveTo(infoX + 26, ry - 32);
            ctx.lineTo(infoX + infoW - 26, ry - 32);
            ctx.strokeStyle = 'rgba(148, 163, 184, 0.14)';
            ctx.lineWidth = 1;
            ctx.stroke();
        }
        ctx.font = `800 16px ${FONT_SANS}`;
        ctx.fillStyle = '#94a3b8';
        ctx.fillText(row.label, infoX + 28, ry);

        ctx.font = row.mono ? `800 20px ${FONT_MONO}` : `800 20px ${FONT_SANS}`;
        ctx.fillStyle = '#ffffff';
        ctx.textAlign = 'right';
        ctx.fillText(wrapLines(ctx, row.value, 430, 1)[0], infoX + infoW - 28, ry);
        ctx.textAlign = 'left';
    });

    // 4. Bottom Verification QR Card + Company Contact
    const qrSectionY = infoY + boxH + 26;
    const qrSectionH = height - qrSectionY - 62;
    drawRoundedRect(ctx, infoX, qrSectionY, infoW, Math.max(220, qrSectionH), 26);
    ctx.fillStyle = 'rgba(15, 23, 42, 0.92)';
    ctx.fill();
    ctx.strokeStyle = pal.border;
    ctx.lineWidth = 2;
    ctx.stroke();

    // QR Code white frame on left
    const qrBoxSize = 186;
    const qrX = infoX + 24;
    const qrY = qrSectionY + (Math.max(220, qrSectionH) - qrBoxSize) / 2;
    drawRoundedRect(ctx, qrX, qrY, qrBoxSize, qrBoxSize, 18);
    ctx.fillStyle = '#ffffff';
    ctx.fill();
    if (qrImg) {
        ctx.drawImage(qrImg, qrX + 10, qrY + 10, qrBoxSize - 20, qrBoxSize - 20);
    }

    // Verification copy on right of QR
    const rx = qrX + qrBoxSize + 28;
    const rw = infoX + infoW - rx - 24;
    ctx.font = `900 22px ${FONT_SANS}`;
    ctx.fillStyle = pal.text;
    ctx.fillText('VERIFIKASI KEASLIAN RESMI', rx, qrY + 34);

    ctx.font = `600 18px ${FONT_SANS}`;
    ctx.fillStyle = '#e2e8f0';
    const vLines = wrapLines(ctx, 'Scan QR Code di samping dengan kamera HP untuk memastikan status aktif & legalitas mitra secara real-time.', rw, 3);
    vLines.forEach((vl, vi) => {
        ctx.fillText(vl, rx, qrY + 68 + vi * 25);
    });

    ctx.font = `700 17px ${FONT_MONO}`;
    ctx.fillStyle = '#94a3b8';
    ctx.fillText(`Hotline: ${company.phone || '-'}`, rx, qrY + 158);
    if (company.website) {
        ctx.fillText(company.website, rx, qrY + 182);
    }

    const slug = String(credential.outlet_name || credential.full_name || 'mitra')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

    const link = document.createElement('a');
    link.download = `id-card-mitra-resmi-${slug || 'vizbill'}.png`;
    link.href = canvas.toDataURL('image/png', 1.0);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}
