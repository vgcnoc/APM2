/**
 * Auto-Synced HD PNG Poster Generator for Partner Benefit Banners.
 * Renders crisp, agency-grade promotional posters directly from live settings
 * with zero external dependencies or CORS issues.
 */

const ACCENT_PALETTES = {
    emerald: {
        primary: '#10b981',
        secondary: '#14b8a6',
        softBg: 'rgba(16, 185, 129, 0.14)',
        border: 'rgba(52, 211, 153, 0.45)',
        text: '#6ee7b7',
        badgeBg: '#10b981',
        badgeText: '#022c22',
    },
    sky: {
        primary: '#0ea5e9',
        secondary: '#38bdf8',
        softBg: 'rgba(14, 165, 233, 0.14)',
        border: 'rgba(56, 189, 248, 0.45)',
        text: '#7dd3fc',
        badgeBg: '#38bdf8',
        badgeText: '#082f49',
    },
    indigo: {
        primary: '#6366f1',
        secondary: '#8b5cf6',
        softBg: 'rgba(99, 102, 241, 0.16)',
        border: 'rgba(129, 140, 248, 0.5)',
        text: '#a5b4fc',
        badgeBg: '#818cf8',
        badgeText: '#1e1b4b',
    },
    amber: {
        primary: '#f59e0b',
        secondary: '#eab308',
        softBg: 'rgba(245, 158, 11, 0.16)',
        border: 'rgba(251, 191, 36, 0.5)',
        text: '#fcd34d',
        badgeBg: '#fbbf24',
        badgeText: '#451a03',
    },
};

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

function wrapText(ctx, text, maxWidth, maxLines = 3) {
    const words = String(text || '').trim().split(/\s+/).filter(Boolean);
    if (words.length === 0) return [];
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
    if (lines.length < maxLines) {
        lines.push(current);
    } else if (lines.length === maxLines) {
        let last = lines[maxLines - 1];
        while (ctx.measureText(`${last}…`).width > maxWidth && last.length > 4) {
            last = last.slice(0, -1);
        }
        if (words.join(' ') !== lines.join(' ')) {
            lines[maxLines - 1] = `${last}…`;
        }
    }
    return lines;
}

function triggerDownload(canvas, filename) {
    const link = document.createElement('a');
    link.download = filename;
    link.href = canvas.toDataURL('image/png', 1.0);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

function slugify(str) {
    return String(str || 'banner')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '') || 'banner';
}

function drawBackground(ctx, width, height, accentColor = '#6366f1', secondaryColor = '#10b981') {
    const bgGrad = ctx.createLinearGradient(0, 0, width, height);
    bgGrad.addColorStop(0, '#070b1a');
    bgGrad.addColorStop(0.5, '#0f172a');
    bgGrad.addColorStop(1, '#111827');
    ctx.fillStyle = bgGrad;
    ctx.fillRect(0, 0, width, height);

    // Subtle radial glows
    const g1 = ctx.createRadialGradient(width * 0.85, height * 0.12, 10, width * 0.85, height * 0.12, width * 0.45);
    g1.addColorStop(0, `${accentColor}38`);
    g1.addColorStop(1, 'rgba(0,0,0,0)');
    ctx.fillStyle = g1;
    ctx.fillRect(0, 0, width, height);

    const g2 = ctx.createRadialGradient(width * 0.12, height * 0.88, 10, width * 0.12, height * 0.88, width * 0.45);
    g2.addColorStop(0, `${secondaryColor}2e`);
    g2.addColorStop(1, 'rgba(0,0,0,0)');
    ctx.fillStyle = g2;
    ctx.fillRect(0, 0, width, height);

    // Top accent bar
    const barGrad = ctx.createLinearGradient(0, 0, width, 0);
    barGrad.addColorStop(0, accentColor);
    barGrad.addColorStop(0.5, secondaryColor);
    barGrad.addColorStop(1, '#fbbf24');
    ctx.fillStyle = barGrad;
    ctx.fillRect(0, 0, width, 8);
}

/**
 * Download Poster Khusus 1 Level Akun (Portrait HD 1080x1350 - ideal untuk Status WA / IG / Cetak)
 */
export function downloadSingleTierPoster({
    tier,
    brandName = 'VIRUZS GLOBAL CONNECTION',
    promoText = '',
    partnerName = '',
    referralCode = '',
    contactWa = '',
}) {
    if (!tier) return;
    const width = 1080;
    const height = 1350;
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const palette = ACCENT_PALETTES[tier.accent] || ACCENT_PALETTES.indigo;
    const fontSans = 'Inter, "Segoe UI", system-ui, -apple-system, sans-serif';
    const fontMono = 'Consolas, "SFMono-Regular", ui-monospace, monospace';

    drawBackground(ctx, width, height, palette.primary, palette.secondary);

    // Outer card frame
    drawRoundedRect(ctx, 42, 42, width - 84, height - 84, 36);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.03)';
    ctx.fill();
    ctx.strokeStyle = 'rgba(255, 255, 255, 0.10)';
    ctx.lineWidth = 2;
    ctx.stroke();

    // Header brand pill
    let y = 94;
    ctx.font = `800 22px ${fontSans}`;
    ctx.fillStyle = palette.text;
    ctx.fillText(brandName.toUpperCase(), 84, y);

    // Level pill on top-right
    const lvlText = `LEVEL ${tier.rank || 1} KEMITRAAN`;
    ctx.font = `800 20px ${fontSans}`;
    const lvlW = ctx.measureText(lvlText).width + 44;
    drawRoundedRect(ctx, width - 84 - lvlW, y - 30, lvlW, 44, 22);
    ctx.fillStyle = palette.softBg;
    ctx.fill();
    ctx.strokeStyle = palette.border;
    ctx.lineWidth = 1.5;
    ctx.stroke();
    ctx.fillStyle = palette.text;
    ctx.fillText(lvlText, width - 84 - lvlW + 22, y - 1);

    // Title
    y += 78;
    ctx.font = `900 58px ${fontSans}`;
    ctx.fillStyle = '#ffffff';
    ctx.fillText(`Keuntungan Akun`, 84, y);

    y += 68;
    const titleGrad = ctx.createLinearGradient(84, y - 50, 760, y);
    titleGrad.addColorStop(0, '#ffffff');
    titleGrad.addColorStop(1, palette.text);
    ctx.fillStyle = titleGrad;
    ctx.font = `900 62px ${fontSans}`;
    const labelLines = wrapText(ctx, tier.label, width - 168, 2);
    labelLines.forEach((line, idx) => {
        ctx.fillText(line, 84, y + idx * 66);
    });
    y += (labelLines.length - 1) * 66 + 38;

    // Tagline
    ctx.font = `500 25px ${fontSans}`;
    ctx.fillStyle = '#cbd5e1';
    const tagLines = wrapText(ctx, tier.tagline || '', width - 168, 2);
    tagLines.forEach((line, idx) => {
        ctx.fillText(line, 84, y + idx * 34);
    });
    y += tagLines.length * 34 + 26;

    // Promo Ribbon (if provided)
    if (promoText && promoText.trim() !== '') {
        drawRoundedRect(ctx, 84, y, width - 168, 72, 20);
        ctx.fillStyle = 'rgba(251, 191, 36, 0.15)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(251, 191, 36, 0.5)';
        ctx.lineWidth = 1.5;
        ctx.stroke();

        drawRoundedRect(ctx, 104, y + 18, 96, 36, 10);
        ctx.fillStyle = '#fbbf24';
        ctx.fill();
        ctx.font = `900 18px ${fontSans}`;
        ctx.fillStyle = '#451a03';
        ctx.fillText('PROMO', 118, y + 43);

        ctx.font = `700 22px ${fontSans}`;
        ctx.fillStyle = '#fef3c7';
        const promoLines = wrapText(ctx, promoText.trim(), width - 310, 2);
        promoLines.forEach((line, idx) => {
            ctx.fillText(line, 218, y + (promoLines.length === 1 ? 43 : 30 + idx * 26));
        });
        y += 96;
    }

    // Benefit Highlight Cards (2x2 Grid untuk <=4 kartu, 2x3 Grid rapi untuk 6 kartu Master Biller)
    const highlights = (tier.highlights || []).slice(0, 6);
    const isSixCards = highlights.length > 4;
    const footerY = height - (isSixCards ? 196 : 220);
    const cardGap = isSixCards ? 16 : 24;
    const cardW = (width - 168 - cardGap) / 2;
    const rowsCount = Math.ceil(highlights.length / 2);
    const availableH = Math.max(360, footerY - y - 24);
    const cardH = isSixCards
        ? Math.min(208, Math.floor((availableH - cardGap * (rowsCount - 1)) / rowsCount))
        : 265;

    highlights.forEach((item, idx) => {
        const col = idx % 2;
        const row = Math.floor(idx / 2);
        const cx = 84 + col * (cardW + cardGap);
        const cy = y + row * (cardH + cardGap);

        drawRoundedRect(ctx, cx, cy, cardW, cardH, isSixCards ? 22 : 26);
        ctx.fillStyle = 'rgba(30, 41, 59, 0.78)';
        ctx.fill();
        ctx.strokeStyle = idx === 0 || idx === 1 ? palette.border : 'rgba(148, 163, 184, 0.25)';
        ctx.lineWidth = 2;
        ctx.stroke();

        // Top mini bar inside card
        drawRoundedRect(ctx, cx + 24, cy + (isSixCards ? 18 : 26), 44, 5, 3);
        ctx.fillStyle = palette.primary;
        ctx.fill();

        // Card title
        ctx.font = `800 ${isSixCards ? 16 : 19}px ${fontSans}`;
        ctx.fillStyle = '#94a3b8';
        ctx.fillText(String(item.title || '').toUpperCase(), cx + 24, cy + (isSixCards ? 48 : 66));

        // Card main value
        ctx.font = `900 ${isSixCards ? 25 : 32}px ${fontSans}`;
        ctx.fillStyle = '#ffffff';
        const valLines = wrapText(ctx, item.value || '-', cardW - 48, isSixCards ? 1 : 2);
        valLines.forEach((vl, vi) => {
            ctx.fillText(vl, cx + 24, cy + (isSixCards ? 82 : 112) + vi * (isSixCards ? 30 : 38));
        });

        // Card description
        ctx.font = `500 ${isSixCards ? 17 : 20}px ${fontSans}`;
        ctx.fillStyle = '#cbd5e1';
        const descStartY = isSixCards
            ? cy + 112
            : cy + 126 + valLines.length * 36;
        const descLines = wrapText(ctx, item.desc || '', cardW - 48, isSixCards ? 3 : 3);
        descLines.forEach((dl, di) => {
            ctx.fillText(dl, cx + 24, descStartY + di * (isSixCards ? 22 : 27));
        });
    });

    // Footer CTA Box
    drawRoundedRect(ctx, 84, footerY, width - 168, isSixCards ? 124 : 132, 26);
    const footGrad = ctx.createLinearGradient(84, footerY, width - 84, footerY + 132);
    footGrad.addColorStop(0, palette.softBg);
    footGrad.addColorStop(1, 'rgba(30, 41, 59, 0.85)');
    ctx.fillStyle = footGrad;
    ctx.fill();
    ctx.strokeStyle = palette.border;
    ctx.lineWidth = 1.8;
    ctx.stroke();

    ctx.font = `800 22px ${fontSans}`;
    ctx.fillStyle = '#ffffff';
    const ctaTitle = partnerName
        ? `Bergabung Bersama ${partnerName}`
        : `Tertarik Bergabung / Upgrade ke ${tier.label}?`;
    ctx.fillText(wrapText(ctx, ctaTitle, width - 260, 1)[0] || ctaTitle, 114, footerY + 48);

    ctx.font = `600 21px ${fontSans}`;
    ctx.fillStyle = '#cbd5e1';
    const subParts = [];
    if (referralCode) subParts.push(`Kode Referral: ${referralCode}`);
    if (contactWa) subParts.push(`WhatsApp: ${contactWa}`);
    subParts.push(`Modal Awal ${tier.min_deposit_formatted}`);
    ctx.fillText(wrapText(ctx, subParts.join('  •  '), width - 260, 1)[0] || '', 114, footerY + 84);

    ctx.font = `600 17px ${fontMono}`;
    ctx.fillStyle = '#94a3b8';
    const todayStr = new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
    ctx.fillText(`Info Resmi & Terbaru per ${todayStr}`, 114, footerY + 114);

    triggerDownload(canvas, `banner-keuntungan-${slugify(tier.label)}.png`);
}

/**
 * Download Poster Perbandingan Lengkap 4 Level Akun (Landscape HD 1600x1040 - ideal untuk Presentasi / Grup WA / Cetak)
 */
export function downloadAllTiersPoster({
    tiers = [],
    brandName = 'VIRUZS GLOBAL CONNECTION',
    promoText = '',
    partnerName = '',
    referralCode = '',
    contactWa = '',
}) {
    if (!tiers || tiers.length === 0) return;
    const width = 1600;
    const height = 1140;
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const fontSans = 'Inter, "Segoe UI", system-ui, -apple-system, sans-serif';
    const fontMono = 'Consolas, "SFMono-Regular", ui-monospace, monospace';

    drawBackground(ctx, width, height, '#6366f1', '#10b981');

    // Outer frame
    drawRoundedRect(ctx, 36, 36, width - 72, height - 72, 32);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.025)';
    ctx.fill();
    ctx.strokeStyle = 'rgba(255, 255, 255, 0.09)';
    ctx.lineWidth = 2;
    ctx.stroke();

    // Header
    ctx.font = `800 20px ${fontSans}`;
    ctx.fillStyle = '#a5b4fc';
    ctx.fillText(brandName.toUpperCase(), 72, 86);

    ctx.font = `900 44px ${fontSans}`;
    ctx.fillStyle = '#ffffff';
    ctx.fillText('Perbandingan 4 Jenjang Kemitraan & Keuntungan', 72, 140);

    // Promo Pill on top-right or subtitle below
    if (promoText && promoText.trim() !== '') {
        drawRoundedRect(ctx, 72, 160, width - 144, 52, 14);
        ctx.fillStyle = 'rgba(251, 191, 36, 0.14)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(251, 191, 36, 0.45)';
        ctx.lineWidth = 1.5;
        ctx.stroke();

        drawRoundedRect(ctx, 86, 171, 86, 30, 8);
        ctx.fillStyle = '#fbbf24';
        ctx.fill();
        ctx.font = `900 15px ${fontSans}`;
        ctx.fillStyle = '#451a03';
        ctx.fillText('PROMO', 99, 191);

        ctx.font = `700 19px ${fontSans}`;
        ctx.fillStyle = '#fef3c7';
        ctx.fillText(wrapText(ctx, promoText.trim(), width - 280, 1)[0] || '', 186, 193);
    } else {
        ctx.font = `500 21px ${fontSans}`;
        ctx.fillStyle = '#94a3b8';
        ctx.fillText('Pilih jenjang akun mitra sesuai kebutuhan usaha Anda — bebas iuran bulanan, saldo tidak hangus, dan cuan berlipat.', 72, 178);
    }

    // 4 Columns Grid
    const topY = promoText && promoText.trim() !== '' ? 234 : 208;
    const colGap = 22;
    const colW = (width - 144 - colGap * 3) / 4;
    const colH = 760;

    tiers.slice(0, 4).forEach((tier, idx) => {
        const pal = ACCENT_PALETTES[tier.accent] || ACCENT_PALETTES.indigo;
        const x = 72 + idx * (colW + colGap);
        const y = topY;

        drawRoundedRect(ctx, x, y, colW, colH, 24);
        ctx.fillStyle = tier.type === 'master_biller' ? 'rgba(30, 27, 75, 0.85)' : 'rgba(15, 23, 42, 0.82)';
        ctx.fill();
        ctx.strokeStyle = pal.border;
        ctx.lineWidth = tier.type === 'master_biller' ? 2.5 : 1.8;
        ctx.stroke();

        // Top color bar
        drawRoundedRect(ctx, x, y, colW, 8, 8);
        ctx.fillStyle = pal.primary;
        ctx.fill();

        // Level badge
        const badgeText = `LEVEL ${tier.rank || idx + 1}`;
        ctx.font = `800 14px ${fontSans}`;
        const bw = ctx.measureText(badgeText).width + 24;
        drawRoundedRect(ctx, x + 22, y + 26, bw, 28, 14);
        ctx.fillStyle = pal.softBg;
        ctx.fill();
        ctx.fillStyle = pal.text;
        ctx.fillText(badgeText, x + 34, y + 45);

        // Tier Name
        ctx.font = `900 26px ${fontSans}`;
        ctx.fillStyle = '#ffffff';
        const nameLines = wrapText(ctx, tier.label, colW - 44, 2);
        nameLines.forEach((nl, ni) => {
            ctx.fillText(nl, x + 22, y + 90 + ni * 31);
        });

        // Min Deposit Pill
        const minY = y + 98 + nameLines.length * 30;
        drawRoundedRect(ctx, x + 22, minY, colW - 44, 58, 14);
        ctx.fillStyle = pal.softBg;
        ctx.fill();
        ctx.strokeStyle = pal.border;
        ctx.lineWidth = 1.2;
        ctx.stroke();

        ctx.font = `700 13px ${fontSans}`;
        ctx.fillStyle = pal.text;
        ctx.fillText('MINIMAL MODAL AWAL', x + 36, minY + 21);
        ctx.font = `900 24px ${fontMono}`;
        ctx.fillStyle = '#ffffff';
        ctx.fillText(tier.min_deposit_formatted || '-', x + 36, minY + 48);

        // Highlights List (skip min_deposit since already shown as hero pill, support up to 5 items so Master Biller shows ALL benefits!)
        const listItems = (tier.highlights || []).filter((h) => h.key !== 'min_deposit').slice(0, 5);
        const startItemY = minY + 78;
        const availColH = (y + colH - 22) - startItemY;
        const itemCount = Math.max(1, listItems.length);
        const isDense = itemCount > 3;
        const itemGap = isDense ? 10 : 14;
        const itemH = Math.floor((availColH - itemGap * (itemCount - 1)) / itemCount);

        let iy = startItemY;
        listItems.forEach((item) => {
            drawRoundedRect(ctx, x + 20, iy, colW - 40, itemH, isDense ? 13 : 16);
            ctx.fillStyle = 'rgba(255, 255, 255, 0.045)';
            ctx.fill();
            ctx.strokeStyle = 'rgba(148, 163, 184, 0.16)';
            ctx.lineWidth = 1;
            ctx.stroke();

            ctx.font = `700 ${isDense ? 12 : 13}px ${fontSans}`;
            ctx.fillStyle = '#94a3b8';
            ctx.fillText(String(item.title || '').toUpperCase(), x + 32, iy + (isDense ? 20 : 26));

            ctx.font = `900 ${isDense ? 17 : 20}px ${fontSans}`;
            ctx.fillStyle = pal.text;
            const vLines = wrapText(ctx, item.value || '-', colW - 64, 1);
            ctx.fillText(vLines[0] || '-', x + 32, iy + (isDense ? 42 : 54));

            ctx.font = `500 ${isDense ? 12.5 : 14.5}px ${fontSans}`;
            ctx.fillStyle = '#cbd5e1';
            const dLines = wrapText(ctx, item.desc || '', colW - 64, isDense ? 2 : 3);
            dLines.forEach((dl, di) => {
                ctx.fillText(dl, x + 32, iy + (isDense ? 62 : 80) + di * (isDense ? 16 : 20));
            });

            iy += itemH + itemGap;
        });
    });

    // Bottom Footer Strip
    const fy = height - 108;
    ctx.font = `700 19px ${fontSans}`;
    ctx.fillStyle = '#e2e8f0';
    const footLeft = [];
    if (partnerName) footLeft.push(`Mitra: ${partnerName}`);
    if (referralCode) footLeft.push(`Kode Referral: ${referralCode}`);
    if (contactWa) footLeft.push(`Hubungi WA: ${contactWa}`);
    ctx.fillText(footLeft.length > 0 ? footLeft.join('   •   ') : 'Daftar mandiri atau hubungi Admin untuk upgrade jenjang kemitraan Anda.', 72, fy + 26);

    ctx.font = `600 16px ${fontMono}`;
    ctx.fillStyle = '#94a3b8';
    const dateStr = new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
    const rightTxt = `Update Resmi: ${dateStr}`;
    const rw = ctx.measureText(rightTxt).width;
    ctx.fillText(rightTxt, width - 72 - rw, fy + 26);

    triggerDownload(canvas, 'banner-keuntungan-4-jenjang-mitra.png');
}
