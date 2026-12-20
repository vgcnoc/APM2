import QRCode from 'qrcode';

/**
 * Executive HD PNG ID Card Generator for Official Partners (Reseller / Biller / Master Biller).
 * Uses the official VIRUZS purple-and-white corporate template (/images/partner-id-card-bg.jpg)
 * at crisp 2:3 CR80 portrait resolution (1024 x 1536 px) with real scannable QR verification.
 */

export const PARTNER_ID_CARD_BG_URL = '/images/partner-id-card-bg.jpg';

const TIER_STYLES = {
    emerald: {
        gradStart: '#059669',
        gradEnd: '#0d9488',
        ring: '#10b981',
        pillBgStart: '#059669',
        pillBgEnd: '#10b981',
        pillText: '#ffffff',
        accentText: '#047857',
        softTint: 'rgba(16, 185, 129, 0.12)',
        softBorder: 'rgba(16, 185, 129, 0.30)',
    },
    sky: {
        gradStart: '#0284c7',
        gradEnd: '#2563eb',
        ring: '#0ea5e9',
        pillBgStart: '#0284c7',
        pillBgEnd: '#0ea5e9',
        pillText: '#ffffff',
        accentText: '#0369a1',
        softTint: 'rgba(14, 165, 233, 0.12)',
        softBorder: 'rgba(14, 165, 233, 0.30)',
    },
    indigo: {
        gradStart: '#6d28d9',
        gradEnd: '#4f46e5',
        ring: '#7c3aed',
        pillBgStart: '#6d28d9',
        pillBgEnd: '#7c3aed',
        pillText: '#ffffff',
        accentText: '#5b21b6',
        softTint: 'rgba(124, 58, 237, 0.11)',
        softBorder: 'rgba(124, 58, 237, 0.28)',
    },
    amber: {
        gradStart: '#b45309',
        gradEnd: '#d97706',
        ring: '#f59e0b',
        pillBgStart: '#92400e',
        pillBgEnd: '#d97706',
        pillText: '#fffbeb',
        accentText: '#b45309',
        softTint: 'rgba(245, 158, 11, 0.14)',
        softBorder: 'rgba(217, 119, 6, 0.34)',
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

function truncateLine(ctx, text, maxWidth) {
    const str = String(text || '-').trim();
    if (ctx.measureText(str).width <= maxWidth) return str;
    let out = str;
    while (out.length > 1 && ctx.measureText(`${out}…`).width > maxWidth) {
        out = out.slice(0, -1);
    }
    return `${out}…`;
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

function drawFallbackPurpleBackground(ctx, width, height) {
    const base = ctx.createLinearGradient(0, 0, 0, height);
    base.addColorStop(0, '#f8f6fd');
    base.addColorStop(0.55, '#ffffff');
    base.addColorStop(1, '#f3edfc');
    ctx.fillStyle = base;
    ctx.fillRect(0, 0, width, height);

    // Top-left royal purple wave
    ctx.beginPath();
    ctx.moveTo(0, 0);
    ctx.lineTo(width * 0.72, 0);
    ctx.quadraticCurveTo(width * 0.28, height * 0.04, 0, height * 0.25);
    ctx.closePath();
    const topGrad = ctx.createLinearGradient(0, 0, width * 0.65, height * 0.22);
    topGrad.addColorStop(0, '#4c0575');
    topGrad.addColorStop(0.6, '#7e0cc4');
    topGrad.addColorStop(1, '#a855f7');
    ctx.fillStyle = topGrad;
    ctx.fill();

    // Bottom royal purple wave
    ctx.beginPath();
    ctx.moveTo(0, height * 0.91);
    ctx.quadraticCurveTo(width * 0.56, height * 1.0, width, height * 0.79);
    ctx.lineTo(width, height);
    ctx.lineTo(0, height);
    ctx.closePath();
    const botGrad = ctx.createLinearGradient(0, height * 0.85, width, height);
    botGrad.addColorStop(0, '#6b12b8');
    botGrad.addColorStop(1, '#3b0764');
    ctx.fillStyle = botGrad;
    ctx.fill();
}

function drawCornerBrackets(ctx, x, y, size, len, color) {
    ctx.save();
    ctx.strokeStyle = color;
    ctx.lineWidth = 4;
    ctx.lineCap = 'round';

    // Top-left
    ctx.beginPath();
    ctx.moveTo(x, y + len);
    ctx.lineTo(x, y);
    ctx.lineTo(x + len, y);
    ctx.stroke();

    // Top-right
    ctx.beginPath();
    ctx.moveTo(x + size - len, y);
    ctx.lineTo(x + size, y);
    ctx.lineTo(x + size, y + len);
    ctx.stroke();

    // Bottom-left
    ctx.beginPath();
    ctx.moveTo(x, y + size - len);
    ctx.lineTo(x, y + size);
    ctx.lineTo(x + len, y + size);
    ctx.stroke();

    // Bottom-right
    ctx.beginPath();
    ctx.moveTo(x + size - len, y + size);
    ctx.lineTo(x + size, y + size);
    ctx.lineTo(x + size, y + size - len);
    ctx.stroke();

    ctx.restore();
}

export async function generateQrDataUrl(text, width = 240) {
    if (!text) return '';
    try {
        return await QRCode.toDataURL(text, {
            width,
            margin: 1,
            color: { dark: '#1e0b4b', light: '#ffffff' },
        });
    } catch (e) {
        return '';
    }
}

export async function downloadPartnerIdCardPng(credential) {
    if (!credential) return;

    // Exact 2:3 native aspect ratio matching the official 682x1024 corporate template
    const width = 1024;
    const height = 1536;
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const tier = TIER_STYLES[credential.accent] || TIER_STYLES.indigo;
    const company = credential.company || {};

    // Load official background, QR code, and company logo in parallel
    const [bgImg, qrDataUrl, logoImg] = await Promise.all([
        loadImageSafe(PARTNER_ID_CARD_BG_URL),
        generateQrDataUrl(credential.verify_url, 280),
        loadImageSafe(company.logo_url),
    ]);
    const qrImg = await loadImageSafe(qrDataUrl);

    // 1. Clip entire card to sleek rounded PVC card corners
    ctx.save();
    drawRoundedRect(ctx, 0, 0, width, height, 46);
    ctx.clip();

    if (bgImg) {
        ctx.drawImage(bgImg, 0, 0, width, height);
    } else {
        drawFallbackPurpleBackground(ctx, width, height);
    }

    // Subtle executive light sheen & crisp inner card border
    const sheen = ctx.createLinearGradient(0, 0, width, height * 0.5);
    sheen.addColorStop(0, 'rgba(255, 255, 255, 0.08)');
    sheen.addColorStop(0.5, 'rgba(255, 255, 255, 0.0)');
    sheen.addColorStop(1, 'rgba(109, 40, 217, 0.03)');
    ctx.fillStyle = sheen;
    ctx.fillRect(0, 0, width, height);

    // Subtle lanyard slot indicator at top-center
    drawRoundedRect(ctx, width / 2 - 58, 28, 116, 16, 8);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.72)';
    ctx.fill();
    ctx.strokeStyle = 'rgba(88, 28, 135, 0.25)';
    ctx.lineWidth = 2;
    ctx.stroke();

    // 2. Centered Corporate Brand Header (safe inside bright pearl center)
    const brandTopY = 102;
    let headerBottomY = brandTopY + 106;
    if (logoImg) {
        const isWideLogo = logoImg.width / Math.max(1, logoImg.height) > 1.35;
        const boxW = isWideLogo ? 240 : 108;
        const boxH = isWideLogo ? 88 : 108;
        const bx = (width - boxW) / 2;
        ctx.save();
        ctx.shadowColor = 'rgba(88, 28, 135, 0.14)';
        ctx.shadowBlur = 24;
        ctx.shadowOffsetY = 8;
        drawRoundedRect(ctx, bx, brandTopY, boxW, boxH, 24);
        ctx.fillStyle = 'rgba(255, 255, 255, 0.96)';
        ctx.fill();
        ctx.restore();

        drawRoundedRect(ctx, bx, brandTopY, boxW, boxH, 24);
        ctx.strokeStyle = 'rgba(124, 58, 237, 0.22)';
        ctx.lineWidth = 2;
        ctx.stroke();

        const padX = isWideLogo ? 22 : 14;
        const padY = 14;
        const scale = Math.min((boxW - padX * 2) / logoImg.width, (boxH - padY * 2) / logoImg.height);
        const lw = logoImg.width * scale;
        const lh = logoImg.height * scale;
        ctx.drawImage(logoImg, bx + (boxW - lw) / 2, brandTopY + (boxH - lh) / 2, lw, lh);
        headerBottomY = brandTopY + boxH;
    } else {
        const boxW = 100;
        const bx = (width - boxW) / 2;
        drawRoundedRect(ctx, bx, brandTopY, boxW, boxW, 26);
        const monoGrad = ctx.createLinearGradient(bx, brandTopY, bx + boxW, brandTopY + boxW);
        monoGrad.addColorStop(0, '#581c87');
        monoGrad.addColorStop(1, '#9333ea');
        ctx.fillStyle = monoGrad;
        ctx.fill();

        ctx.font = `900 36px ${FONT_SANS}`;
        ctx.fillStyle = '#ffffff';
        ctx.textAlign = 'center';
        ctx.fillText('VGC', width / 2, brandTopY + 63);
        headerBottomY = brandTopY + boxW;
    }

    ctx.textAlign = 'center';
    ctx.font = `900 30px ${FONT_SANS}`;
    ctx.fillStyle = '#1e0b4b';
    const compName = (company.name || 'PT. VIRUZS GLOBAL CONNECTION').toUpperCase();
    ctx.fillText(truncateLine(ctx, compName, width - 220), width / 2, headerBottomY + 40);

    // Decorative micro-header with side lines: KARTU IDENTITAS MITRA RESMI
    const subText = 'KARTU IDENTITAS MITRA RESMI';
    ctx.font = `800 17px ${FONT_SANS}`;
    const subW = ctx.measureText(subText).width;
    ctx.fillStyle = '#7c3aed';
    ctx.fillText(subText, width / 2, headerBottomY + 72);

    ctx.strokeStyle = 'rgba(124, 58, 237, 0.35)';
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.moveTo(width / 2 - subW / 2 - 54, headerBottomY + 66);
    ctx.lineTo(width / 2 - subW / 2 - 14, headerBottomY + 66);
    ctx.moveTo(width / 2 + subW / 2 + 14, headerBottomY + 66);
    ctx.lineTo(width / 2 + subW / 2 + 54, headerBottomY + 66);
    ctx.stroke();

    // 3. Executive Avatar Emblem + Verified Checkmark Seal
    const avatarCenterY = 414;
    const avatarR = 84;

    // Outer ambient purple halo
    ctx.beginPath();
    ctx.arc(width / 2, avatarCenterY, avatarR + 18, 0, Math.PI * 2);
    ctx.fillStyle = 'rgba(124, 58, 237, 0.09)';
    ctx.fill();

    // Elevated white rim
    ctx.save();
    ctx.shadowColor = 'rgba(88, 28, 135, 0.20)';
    ctx.shadowBlur = 28;
    ctx.shadowOffsetY = 10;
    ctx.beginPath();
    ctx.arc(width / 2, avatarCenterY, avatarR + 8, 0, Math.PI * 2);
    ctx.fillStyle = '#ffffff';
    ctx.fill();
    ctx.restore();

    // Metallic royal-purple / tier gradient ring
    ctx.beginPath();
    ctx.arc(width / 2, avatarCenterY, avatarR + 3, 0, Math.PI * 2);
    const ringGrad = ctx.createLinearGradient(
        width / 2 - avatarR,
        avatarCenterY - avatarR,
        width / 2 + avatarR,
        avatarCenterY + avatarR
    );
    ringGrad.addColorStop(0, '#581c87');
    ringGrad.addColorStop(0.5, '#9333ea');
    ringGrad.addColorStop(1, tier.ring);
    ctx.strokeStyle = ringGrad;
    ctx.lineWidth = 5;
    ctx.stroke();

    // Inner deep purple gradient circle
    ctx.beginPath();
    ctx.arc(width / 2, avatarCenterY, avatarR - 3, 0, Math.PI * 2);
    const avGrad = ctx.createLinearGradient(
        width / 2 - avatarR,
        avatarCenterY - avatarR,
        width / 2 + avatarR,
        avatarCenterY + avatarR
    );
    avGrad.addColorStop(0, '#3b0764');
    avGrad.addColorStop(0.55, '#6d28d9');
    avGrad.addColorStop(1, '#9333ea');
    ctx.fillStyle = avGrad;
    ctx.fill();

    // Monogram Initials
    ctx.font = `900 58px ${FONT_SANS}`;
    ctx.fillStyle = '#ffffff';
    ctx.textAlign = 'center';
    ctx.fillText(getInitials(credential.full_name), width / 2, avatarCenterY + 21);

    // Floating Verified Seal at bottom-right of avatar
    const sealX = width / 2 + 64;
    const sealY = avatarCenterY + 60;
    ctx.beginPath();
    ctx.arc(sealX, sealY, 24, 0, Math.PI * 2);
    ctx.fillStyle = '#ffffff';
    ctx.fill();
    ctx.beginPath();
    ctx.arc(sealX, sealY, 19, 0, Math.PI * 2);
    ctx.fillStyle = credential.is_verified_active ? '#10b981' : '#e11d48';
    ctx.fill();
    ctx.font = `900 22px ${FONT_SANS}`;
    ctx.fillStyle = '#ffffff';
    ctx.fillText(credential.is_verified_active ? '✓' : '✕', sealX, sealY + 8);

    // 4. Partner Name, Outlet, Tier Pill & Verified Status Pill
    let cy = 556;
    ctx.font = `900 44px ${FONT_SANS}`;
    ctx.fillStyle = '#1a0b3b';
    const nameLines = wrapLines(ctx, credential.full_name, width - 150, 2);
    nameLines.forEach((nl, idx) => {
        ctx.fillText(nl, width / 2, cy + idx * 48);
    });
    cy += (nameLines.length - 1) * 48 + 36;

    ctx.font = `700 22px ${FONT_SANS}`;
    ctx.fillStyle = '#5b4b8a';
    ctx.fillText(truncateLine(ctx, `Konter / Loket: ${credential.outlet_name}`, width - 160), width / 2, cy);
    cy += 24;

    // Tier Status Badge Pill (centered)
    const tierLabel = String(credential.partner_label || 'Mitra Resmi').toUpperCase();
    ctx.font = `900 21px ${FONT_SANS}`;
    const tierTextW = ctx.measureText(tierLabel).width;
    const tierPillW = Math.max(270, tierTextW + 76);
    const tierPillH = 50;
    const tierPillX = (width - tierPillW) / 2;

    ctx.save();
    ctx.shadowColor = 'rgba(88, 28, 135, 0.22)';
    ctx.shadowBlur = 18;
    ctx.shadowOffsetY = 6;
    drawRoundedRect(ctx, tierPillX, cy, tierPillW, tierPillH, 25);
    const pillGrad = ctx.createLinearGradient(tierPillX, cy, tierPillX + tierPillW, cy + tierPillH);
    pillGrad.addColorStop(0, tier.pillBgStart);
    pillGrad.addColorStop(1, tier.pillBgEnd);
    ctx.fillStyle = pillGrad;
    ctx.fill();
    ctx.restore();

    ctx.fillStyle = tier.pillText;
    ctx.fillText(`★  ${tierLabel}`, width / 2, cy + 33);
    cy += 68;

    // Live Verified Active Micro-Badge
    const statusText = credential.is_verified_active ? '●  TERVERIFIKASI & AKTIF RESMI' : '●  STATUS NONAKTIF';
    ctx.font = `800 16px ${FONT_SANS}`;
    const stW = ctx.measureText(statusText).width + 40;
    drawRoundedRect(ctx, (width - stW) / 2, cy, stW, 34, 17);
    ctx.fillStyle = credential.is_verified_active ? 'rgba(16, 185, 129, 0.12)' : 'rgba(225, 29, 72, 0.12)';
    ctx.fill();
    ctx.strokeStyle = credential.is_verified_active ? 'rgba(16, 185, 129, 0.35)' : 'rgba(225, 29, 72, 0.35)';
    ctx.lineWidth = 1.5;
    ctx.stroke();
    ctx.fillStyle = credential.is_verified_active ? '#047857' : '#be123c';
    ctx.fillText(statusText, width / 2, cy + 23);

    // 5. Smart Frosted Glass Identity Card (2-column modern grid)
    const cardX = 76;
    const cardW = width - 152;
    const cardY = Math.max(760, cy + 54);
    const hasReferral = Boolean(credential.referral_code);
    const cardH = hasReferral ? 286 : 236;

    ctx.save();
    ctx.shadowColor = 'rgba(76, 29, 149, 0.10)';
    ctx.shadowBlur = 28;
    ctx.shadowOffsetY = 10;
    drawRoundedRect(ctx, cardX, cardY, cardW, cardH, 28);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.88)';
    ctx.fill();
    ctx.restore();

    drawRoundedRect(ctx, cardX, cardY, cardW, cardH, 28);
    ctx.strokeStyle = 'rgba(124, 58, 237, 0.20)';
    ctx.lineWidth = 2;
    ctx.stroke();

    // Top Highlight Strip inside Identity Card (ID Mitra)
    ctx.save();
    drawRoundedRect(ctx, cardX, cardY, cardW, 66, 28);
    ctx.clip();
    const stripGrad = ctx.createLinearGradient(cardX, cardY, cardX + cardW, cardY);
    stripGrad.addColorStop(0, 'rgba(109, 40, 217, 0.08)');
    stripGrad.addColorStop(1, 'rgba(147, 51, 234, 0.03)');
    ctx.fillStyle = stripGrad;
    ctx.fillRect(cardX, cardY, cardW, 66);
    ctx.restore();

    ctx.beginPath();
    ctx.moveTo(cardX + 24, cardY + 66);
    ctx.lineTo(cardX + cardW - 24, cardY + 66);
    ctx.strokeStyle = 'rgba(124, 58, 237, 0.14)';
    ctx.lineWidth = 1.5;
    ctx.stroke();

    ctx.textAlign = 'left';
    ctx.font = `800 16px ${FONT_SANS}`;
    ctx.fillStyle = '#6b5b95';
    ctx.fillText('ID REGISTRASI MITRA', cardX + 30, cardY + 40);

    ctx.textAlign = 'right';
    ctx.font = `900 23px ${FONT_MONO}`;
    ctx.fillStyle = '#5b21b6';
    ctx.fillText(credential.partner_code || '-', cardX + cardW - 30, cardY + 41);

    // 2x2 Grid Details
    const col1X = cardX + 30;
    const col2X = cardX + cardW / 2 + 18;
    const colMaxW = cardW / 2 - 48;

    // Vertical center divider
    ctx.beginPath();
    ctx.moveTo(cardX + cardW / 2, cardY + 84);
    ctx.lineTo(cardX + cardW / 2, cardY + 216);
    ctx.strokeStyle = 'rgba(124, 58, 237, 0.12)';
    ctx.lineWidth = 1.5;
    ctx.stroke();

    // Horizontal middle divider
    ctx.beginPath();
    ctx.moveTo(cardX + 24, cardY + 150);
    ctx.lineTo(cardX + cardW - 24, cardY + 150);
    ctx.strokeStyle = 'rgba(124, 58, 237, 0.10)';
    ctx.lineWidth = 1.5;
    ctx.stroke();

    const gridCells = [
        { x: col1X, y: cardY + 102, label: 'WILAYAH LAYANAN', value: credential.area_name, mono: false },
        { x: col2X, y: cardY + 102, label: 'KONTAK WHATSAPP', value: credential.phone, mono: true },
        { x: col1X, y: cardY + 178, label: 'TERDAFTAR SEJAK', value: credential.joined_date, mono: false },
        { x: col2X, y: cardY + 178, label: 'NO. SURAT RESMI', value: credential.letter_number, mono: true },
    ];

    ctx.textAlign = 'left';
    gridCells.forEach((cell) => {
        ctx.font = `800 14px ${FONT_SANS}`;
        ctx.fillStyle = '#7c6fa0';
        ctx.fillText(cell.label, cell.x, cell.y);

        ctx.font = cell.mono ? `800 19px ${FONT_MONO}` : `800 20px ${FONT_SANS}`;
        ctx.fillStyle = '#1e0b4b';
        ctx.fillText(truncateLine(ctx, cell.value, colMaxW), cell.x, cell.y + 30);
    });

    // Optional Master Referral Chip Row inside Identity Card
    if (hasReferral) {
        const refY = cardY + 230;
        drawRoundedRect(ctx, cardX + 24, refY, cardW - 48, 42, 14);
        ctx.fillStyle = 'rgba(245, 158, 11, 0.13)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(217, 119, 6, 0.30)';
        ctx.lineWidth = 1.5;
        ctx.stroke();

        ctx.textAlign = 'left';
        ctx.font = `800 15px ${FONT_SANS}`;
        ctx.fillStyle = '#92400e';
        ctx.fillText('KODE REFERRAL MASTER BILLER', cardX + 42, refY + 27);

        ctx.textAlign = 'right';
        ctx.font = `900 20px ${FONT_MONO}`;
        ctx.fillStyle = '#b45309';
        ctx.fillText(credential.referral_code, cardX + cardW - 42, refY + 28);
    }

    // 6. Smart QR Verification Dock (positioned cleanly above bottom purple wave)
    const qrDockY = cardY + cardH + 24;
    const qrDockH = 224;

    ctx.save();
    ctx.shadowColor = 'rgba(59, 7, 100, 0.16)';
    ctx.shadowBlur = 30;
    ctx.shadowOffsetY = 12;
    drawRoundedRect(ctx, cardX, qrDockY, cardW, qrDockH, 28);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.94)';
    ctx.fill();
    ctx.restore();

    drawRoundedRect(ctx, cardX, qrDockY, cardW, qrDockH, 28);
    ctx.strokeStyle = 'rgba(124, 58, 237, 0.26)';
    ctx.lineWidth = 2;
    ctx.stroke();

    // QR Code Frame on left with smart corner brackets
    const qrBox = 180;
    const qrX = cardX + 24;
    const qrY = qrDockY + (qrDockH - qrBox) / 2;

    drawRoundedRect(ctx, qrX, qrY, qrBox, qrBox, 18);
    ctx.fillStyle = '#ffffff';
    ctx.fill();
    ctx.strokeStyle = 'rgba(124, 58, 237, 0.16)';
    ctx.lineWidth = 1.5;
    ctx.stroke();

    if (qrImg) {
        ctx.drawImage(qrImg, qrX + 12, qrY + 12, qrBox - 24, qrBox - 24);
    }
    drawCornerBrackets(ctx, qrX + 4, qrY + 4, qrBox - 8, 22, '#7c3aed');

    // Verification Copy on right of QR
    const rx = qrX + qrBox + 28;
    const rw = cardX + cardW - rx - 26;
    ctx.textAlign = 'left';

    // Smart Verification Pill
    const vBadge = 'DIGITAL VERIFIED QR';
    ctx.font = `800 13px ${FONT_SANS}`;
    const vbW = ctx.measureText(vBadge).width + 26;
    drawRoundedRect(ctx, rx, qrY + 4, vbW, 26, 13);
    ctx.fillStyle = 'rgba(124, 58, 237, 0.12)';
    ctx.fill();
    ctx.fillStyle = '#6d28d9';
    ctx.fillText(vBadge, rx + 13, qrY + 21);

    ctx.font = `900 24px ${FONT_SANS}`;
    ctx.fillStyle = '#1e0b4b';
    ctx.fillText('Verifikasi Keaslian Mitra', rx, qrY + 58);

    ctx.font = `600 17px ${FONT_SANS}`;
    ctx.fillStyle = '#4c4369';
    const descLines = wrapLines(
        ctx,
        'Scan QR Code ini dengan kamera HP untuk memeriksa status aktif & legalitas mitra secara real-time.',
        rw,
        3
    );
    descLines.forEach((dl, di) => {
        ctx.fillText(dl, rx, qrY + 88 + di * 23);
    });

    // Hotline & Website footer inside QR Dock
    ctx.font = `700 15px ${FONT_MONO}`;
    ctx.fillStyle = '#6d28d9';
    const contactLine = `Hotline: ${company.phone || '-'}${company.website ? '  •  ' + company.website : ''}`;
    ctx.fillText(truncateLine(ctx, contactLine, rw), rx, qrY + 170);

    // 7. Crisp White Micro-Caption Nestled Inside Bottom Royal Purple Wave
    ctx.textAlign = 'right';
    ctx.font = `800 15px ${FONT_SANS}`;
    ctx.fillStyle = 'rgba(255, 255, 255, 0.90)';
    ctx.fillText(
        `AUTHORIZED OFFICIAL PARTNER  •  ${(company.website || 'vizbill.viruzs.net').toUpperCase()}`,
        width - 52,
        height - 38
    );

    // Subtle outer border hairline around entire PVC card
    drawRoundedRect(ctx, 2, 2, width - 4, height - 4, 44);
    ctx.strokeStyle = 'rgba(109, 40, 217, 0.25)';
    ctx.lineWidth = 4;
    ctx.stroke();

    ctx.restore();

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
