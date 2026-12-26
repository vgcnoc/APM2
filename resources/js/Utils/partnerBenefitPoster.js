/**
 * Auto-Synced HD PNG Poster Generator for Partner Benefit Banners.
 * Uses a 2-pass dynamic auto-height layout so EVERY title, rupiah value,
 * full description, tagline, promo, and contact footer renders 100% completely
 * with ZERO truncation ("…") and zero clipping.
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

/**
 * Bungkus teks secara utuh ke beberapa baris tanpa pernah memotong/menyingkat ("…").
 */
function wrapTextFull(ctx, text, maxWidth) {
    const paragraphs = String(text || '').trim().split(/\r?\n/);
    const allLines = [];

    paragraphs.forEach((para) => {
        const words = para.trim().split(/\s+/).filter(Boolean);
        if (words.length === 0) return;
        let current = words[0];

        for (let i = 1; i < words.length; i++) {
            const test = `${current} ${words[i]}`;
            if (ctx.measureText(test).width <= maxWidth) {
                current = test;
            } else {
                allLines.push(current);
                current = words[i];
            }
        }
        allLines.push(current);
    });

    return allLines;
}

function createMeasureCtx() {
    const c = document.createElement('canvas');
    c.width = 16;
    c.height = 16;
    return c.getContext('2d');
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

    const g1 = ctx.createRadialGradient(width * 0.85, height * 0.10, 10, width * 0.85, height * 0.10, width * 0.45);
    g1.addColorStop(0, `${accentColor}38`);
    g1.addColorStop(1, 'rgba(0,0,0,0)');
    ctx.fillStyle = g1;
    ctx.fillRect(0, 0, width, height);

    const g2 = ctx.createRadialGradient(width * 0.12, height * 0.88, 10, width * 0.12, height * 0.88, width * 0.45);
    g2.addColorStop(0, `${secondaryColor}2e`);
    g2.addColorStop(1, 'rgba(0,0,0,0)');
    ctx.fillStyle = g2;
    ctx.fillRect(0, 0, width, height);

    const barGrad = ctx.createLinearGradient(0, 0, width, 0);
    barGrad.addColorStop(0, accentColor);
    barGrad.addColorStop(0.5, secondaryColor);
    barGrad.addColorStop(1, '#fbbf24');
    ctx.fillStyle = barGrad;
    ctx.fillRect(0, 0, width, 8);
}

/**
 * Download Poster Khusus 1 Level Akun (Portrait HD 1080px wide, tinggi otomatis pas & LENGKAP tanpa terpotong).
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
    const mCtx = createMeasureCtx();
    if (!mCtx) return;

    const width = 1080;
    const padX = 84;
    const innerW = width - padX * 2;
    const palette = ACCENT_PALETTES[tier.accent] || ACCENT_PALETTES.indigo;

    // ── PASS 1: Ukur seluruh blok teks tanpa pemotongan ──
    let cursorY = 96; // brand header baseline
    cursorY += 76; // "Keuntungan Akun"
    cursorY += 68; // tier label start

    mCtx.font = `900 60px ${FONT_SANS}`;
    const labelLines = wrapTextFull(mCtx, tier.label, innerW);
    cursorY += (labelLines.length - 1) * 66 + 38;

    mCtx.font = `500 24px ${FONT_SANS}`;
    const tagLines = wrapTextFull(mCtx, tier.tagline || '', innerW);
    cursorY += tagLines.length * 34 + 24;

    let promoLines = [];
    let promoBoxH = 0;
    const cleanPromo = String(promoText || '').trim();
    if (cleanPromo !== '') {
        mCtx.font = `700 22px ${FONT_SANS}`;
        promoLines = wrapTextFull(mCtx, cleanPromo, innerW - 144);
        promoBoxH = Math.max(70, promoLines.length * 30 + 36);
        cursorY += promoBoxH + 26;
    }

    const cardsStartY = cursorY;
    const highlights = tier.highlights || [];
    const cardGap = 22;
    const cardW = (innerW - cardGap) / 2;
    const cardTextW = cardW - 52;

    // Ukur tinggi tiap kartu secara utuh, lalu samakan tinggi per baris (2 kartu/baris)
    const measuredCards = highlights.map((item) => {
        mCtx.font = `800 18px ${FONT_SANS}`;
        const titleLines = wrapTextFull(mCtx, String(item.title || '').toUpperCase(), cardTextW);

        mCtx.font = `900 29px ${FONT_SANS}`;
        const valLines = wrapTextFull(mCtx, item.value || '-', cardTextW);

        mCtx.font = `500 20px ${FONT_SANS}`;
        const descLines = wrapTextFull(mCtx, item.desc || '', cardTextW);

        const contentH =
            26 + // top padding + accent bar
            22 + // gap to title
            titleLines.length * 24 +
            14 + // gap to value
            valLines.length * 36 +
            14 + // gap to desc
            descLines.length * 28 +
            26; // bottom padding

        return {
            item,
            titleLines,
            valLines,
            descLines,
            minH: Math.max(210, contentH),
        };
    });

    const rowHeights = [];
    for (let i = 0; i < measuredCards.length; i += 2) {
        const left = measuredCards[i]?.minH || 210;
        const right = measuredCards[i + 1]?.minH || left;
        rowHeights.push(Math.max(left, right));
    }

    const totalCardsH = rowHeights.reduce((sum, h) => sum + h, 0) + Math.max(0, rowHeights.length - 1) * cardGap;

    // Ukur Footer CTA box secara utuh
    const ctaTitle = partnerName
        ? `Bergabung Bersama ${partnerName}`
        : `Tertarik Bergabung / Upgrade ke ${tier.label}?`;
    const subParts = [];
    if (referralCode) subParts.push(`Kode Referral: ${referralCode}`);
    if (contactWa) subParts.push(`WhatsApp: ${contactWa}`);
    if (tier.min_deposit_formatted) subParts.push(`Modal Awal: ${tier.min_deposit_formatted}`);
    if (tier.repeat_min_deposit_formatted) subParts.push(`Selanjutnya: ${tier.repeat_min_deposit_formatted}`);
    const subLineStr = subParts.join('  •  ');

    mCtx.font = `800 23px ${FONT_SANS}`;
    const ctaTitleLines = wrapTextFull(mCtx, ctaTitle, innerW - 60);
    mCtx.font = `600 21px ${FONT_SANS}`;
    const ctaSubLines = wrapTextFull(mCtx, subLineStr, innerW - 60);
    const footerBoxH = 30 + ctaTitleLines.length * 30 + 10 + ctaSubLines.length * 28 + 38;

    const footerY = cardsStartY + totalCardsH + 30;
    const height = Math.max(1350, footerY + footerBoxH + 84);

    // ── PASS 2: Render HD Canvas dengan tinggi presisi ──
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    drawBackground(ctx, width, height, palette.primary, palette.secondary);

    // Outer card frame
    drawRoundedRect(ctx, 42, 42, width - 84, height - 84, 36);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.03)';
    ctx.fill();
    ctx.strokeStyle = 'rgba(255, 255, 255, 0.10)';
    ctx.lineWidth = 2;
    ctx.stroke();

    // Header brand + Level badge
    let y = 96;
    ctx.font = `800 22px ${FONT_SANS}`;
    ctx.fillStyle = palette.text;
    ctx.fillText(brandName.toUpperCase(), padX, y);

    const lvlText = `LEVEL ${tier.rank || 1} KEMITRAAN`;
    ctx.font = `800 20px ${FONT_SANS}`;
    const lvlW = ctx.measureText(lvlText).width + 44;
    drawRoundedRect(ctx, width - padX - lvlW, y - 30, lvlW, 44, 22);
    ctx.fillStyle = palette.softBg;
    ctx.fill();
    ctx.strokeStyle = palette.border;
    ctx.lineWidth = 1.5;
    ctx.stroke();
    ctx.fillStyle = palette.text;
    ctx.fillText(lvlText, width - padX - lvlW + 22, y - 1);

    // Main title
    y += 76;
    ctx.font = `900 54px ${FONT_SANS}`;
    ctx.fillStyle = '#ffffff';
    ctx.fillText('Keuntungan Akun', padX, y);

    y += 68;
    const titleGrad = ctx.createLinearGradient(padX, y - 50, 780, y);
    titleGrad.addColorStop(0, '#ffffff');
    titleGrad.addColorStop(1, palette.text);
    ctx.fillStyle = titleGrad;
    ctx.font = `900 60px ${FONT_SANS}`;
    labelLines.forEach((line, idx) => {
        ctx.fillText(line, padX, y + idx * 66);
    });
    y += (labelLines.length - 1) * 66 + 38;

    // Tagline
    ctx.font = `500 24px ${FONT_SANS}`;
    ctx.fillStyle = '#cbd5e1';
    tagLines.forEach((line, idx) => {
        ctx.fillText(line, padX, y + idx * 34);
    });
    y += tagLines.length * 34 + 24;

    // Promo Ribbon (utuh tanpa terpotong)
    if (cleanPromo !== '') {
        drawRoundedRect(ctx, padX, y, innerW, promoBoxH, 20);
        ctx.fillStyle = 'rgba(251, 191, 36, 0.15)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(251, 191, 36, 0.5)';
        ctx.lineWidth = 1.5;
        ctx.stroke();

        drawRoundedRect(ctx, padX + 20, y + 18, 96, 36, 10);
        ctx.fillStyle = '#fbbf24';
        ctx.fill();
        ctx.font = `900 18px ${FONT_SANS}`;
        ctx.fillStyle = '#451a03';
        ctx.fillText('PROMO', padX + 34, y + 43);

        ctx.font = `700 22px ${FONT_SANS}`;
        ctx.fillStyle = '#fef3c7';
        promoLines.forEach((line, idx) => {
            ctx.fillText(line, padX + 132, y + 42 + idx * 30);
        });
        y += promoBoxH + 26;
    }

    // Draw all Benefit Cards (2 per row, full text, zero ellipsis)
    let rowY = y;
    for (let r = 0; r < rowHeights.length; r++) {
        const rh = rowHeights[r];
        for (let col = 0; col < 2; col++) {
            const idx = r * 2 + col;
            const mc = measuredCards[idx];
            if (!mc) continue;

            const isSingleLast = idx === measuredCards.length - 1 && col === 0;
            const cx = padX + col * (cardW + cardGap);
            const cw = isSingleLast ? innerW : cardW;

            drawRoundedRect(ctx, cx, rowY, cw, rh, 24);
            ctx.fillStyle = 'rgba(30, 41, 59, 0.80)';
            ctx.fill();
            ctx.strokeStyle = idx < 2 ? palette.border : 'rgba(148, 163, 184, 0.25)';
            ctx.lineWidth = 2;
            ctx.stroke();

            // Accent mini bar
            drawRoundedRect(ctx, cx + 26, rowY + 22, 46, 5, 3);
            ctx.fillStyle = palette.primary;
            ctx.fill();

            let ty = rowY + 56;
            ctx.font = `800 18px ${FONT_SANS}`;
            ctx.fillStyle = '#94a3b8';
            mc.titleLines.forEach((tl, ti) => {
                ctx.fillText(tl, cx + 26, ty + ti * 24);
            });
            ty += mc.titleLines.length * 24 + 18;

            ctx.font = `900 29px ${FONT_SANS}`;
            ctx.fillStyle = '#ffffff';
            mc.valLines.forEach((vl, vi) => {
                ctx.fillText(vl, cx + 26, ty + vi * 36);
            });
            ty += mc.valLines.length * 36 + 10;

            ctx.font = `500 20px ${FONT_SANS}`;
            ctx.fillStyle = '#cbd5e1';
            mc.descLines.forEach((dl, di) => {
                ctx.fillText(dl, cx + 26, ty + di * 28);
            });
        }
        rowY += rh + cardGap;
    }

    // Draw Footer CTA Box (utuh)
    const actualFooterY = height - footerBoxH - 66;
    drawRoundedRect(ctx, padX, actualFooterY, innerW, footerBoxH, 26);
    const footGrad = ctx.createLinearGradient(padX, actualFooterY, width - padX, actualFooterY + footerBoxH);
    footGrad.addColorStop(0, palette.softBg);
    footGrad.addColorStop(1, 'rgba(30, 41, 59, 0.88)');
    ctx.fillStyle = footGrad;
    ctx.fill();
    ctx.strokeStyle = palette.border;
    ctx.lineWidth = 1.8;
    ctx.stroke();

    let fy = actualFooterY + 42;
    ctx.font = `800 23px ${FONT_SANS}`;
    ctx.fillStyle = '#ffffff';
    ctaTitleLines.forEach((line, i) => {
        ctx.fillText(line, padX + 30, fy + i * 30);
    });
    fy += ctaTitleLines.length * 30 + 8;

    ctx.font = `600 21px ${FONT_SANS}`;
    ctx.fillStyle = '#e2e8f0';
    ctaSubLines.forEach((line, i) => {
        ctx.fillText(line, padX + 30, fy + i * 28);
    });
    fy += ctaSubLines.length * 28 + 10;

    ctx.font = `600 17px ${FONT_MONO}`;
    ctx.fillStyle = '#94a3b8';
    const todayStr = new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
    ctx.fillText(`Info Resmi & Terbaru per ${todayStr}`, padX + 30, fy);

    triggerDownload(canvas, `banner-keuntungan-${slugify(tier.label)}.png`);
}

/**
 * Download Poster Perbandingan Lengkap 4 Level Akun
 * (Landscape HD 1720px wide, tinggi otomatis dinamis — 100% seluruh fitur & teks LENGKAP tanpa terpotong "…").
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
    const mCtx = createMeasureCtx();
    if (!mCtx) return;

    const width = 1720;
    const padX = 68;
    const innerW = width - padX * 2;
    const colGap = 20;
    const colW = (innerW - colGap * 3) / 4;
    const cardInnerW = colW - 40;
    const itemTextW = cardInnerW - 28;

    // ── PASS 1: Ukur header + promo + 4 kolom secara penuh ──
    const cleanPromo = String(promoText || '').trim();
    let promoLines = [];
    let promoBoxH = 0;
    let topY = 202;

    if (cleanPromo !== '') {
        mCtx.font = `700 20px ${FONT_SANS}`;
        promoLines = wrapTextFull(mCtx, cleanPromo, innerW - 140);
        promoBoxH = Math.max(54, promoLines.length * 28 + 26);
        topY = 162 + promoBoxH + 22;
    }

    const measuredCols = tiers.slice(0, 4).map((tier) => {
        mCtx.font = `900 26px ${FONT_SANS}`;
        const nameLines = wrapTextFull(mCtx, tier.label, cardInnerW);

        mCtx.font = `500 14.5px ${FONT_SANS}`;
        const tagLines = wrapTextFull(mCtx, tier.tagline || '', cardInnerW);

        const listItems = (tier.highlights || []).filter((h) => h.key !== 'min_deposit' && h.key !== 'repeat_deposit');
        const measuredItems = listItems.map((item) => {
            mCtx.font = `800 13px ${FONT_SANS}`;
            const tLines = wrapTextFull(mCtx, String(item.title || '').toUpperCase(), itemTextW);

            mCtx.font = `900 19px ${FONT_SANS}`;
            const vLines = wrapTextFull(mCtx, item.value || '-', itemTextW);

            mCtx.font = `500 14.5px ${FONT_SANS}`;
            const dLines = wrapTextFull(mCtx, item.desc || '', itemTextW);

            const ih =
                18 + // top pad
                tLines.length * 17 +
                6 +
                vLines.length * 24 +
                6 +
                dLines.length * 19 +
                16; // bottom pad

            return { item, tLines, vLines, dLines, h: ih };
        });

        const heroPillH = tier.repeat_min_deposit_formatted ? 84 : 66;
        const headerPartH =
            26 + // top pad to badge
            28 + // badge
            16 +
            nameLines.length * 32 +
            8 +
            tagLines.length * 19 +
            16 +
            heroPillH + // min deposit hero pill
            18; // gap before items

        const itemsPartH =
            measuredItems.reduce((sum, it) => sum + it.h, 0) +
            Math.max(0, measuredItems.length - 1) * 12 +
            22; // bottom pad

        return {
            tier,
            nameLines,
            tagLines,
            measuredItems,
            totalH: headerPartH + itemsPartH,
        };
    });

    const maxColH = Math.max(...measuredCols.map((c) => c.totalH), 700);
    const footerAreaH = 88;
    const height = Math.max(1120, topY + maxColH + footerAreaH + 46);

    // ── PASS 2: Render HD Canvas dengan tinggi presisi ──
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    drawBackground(ctx, width, height, '#6366f1', '#10b981');

    // Outer frame
    drawRoundedRect(ctx, 34, 34, width - 68, height - 68, 32);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.025)';
    ctx.fill();
    ctx.strokeStyle = 'rgba(255, 255, 255, 0.09)';
    ctx.lineWidth = 2;
    ctx.stroke();

    // Header
    ctx.font = `800 20px ${FONT_SANS}`;
    ctx.fillStyle = '#a5b4fc';
    ctx.fillText(brandName.toUpperCase(), padX, 84);

    ctx.font = `900 44px ${FONT_SANS}`;
    ctx.fillStyle = '#ffffff';
    ctx.fillText('Perbandingan 4 Jenjang Kemitraan & Keuntungan', padX, 138);

    if (cleanPromo !== '') {
        drawRoundedRect(ctx, padX, 160, innerW, promoBoxH, 14);
        ctx.fillStyle = 'rgba(251, 191, 36, 0.14)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(251, 191, 36, 0.45)';
        ctx.lineWidth = 1.5;
        ctx.stroke();

        drawRoundedRect(ctx, padX + 14, 172, 86, 30, 8);
        ctx.fillStyle = '#fbbf24';
        ctx.fill();
        ctx.font = `900 15px ${FONT_SANS}`;
        ctx.fillStyle = '#451a03';
        ctx.fillText('PROMO', padX + 27, 192);

        ctx.font = `700 20px ${FONT_SANS}`;
        ctx.fillStyle = '#fef3c7';
        promoLines.forEach((pl, pi) => {
            ctx.fillText(pl, padX + 114, 194 + pi * 28);
        });
    } else {
        ctx.font = `500 21px ${FONT_SANS}`;
        ctx.fillStyle = '#94a3b8';
        ctx.fillText('Pilih jenjang akun mitra sesuai kebutuhan usaha Anda — bebas iuran bulanan, saldo tidak hangus, dan cuan berlipat.', padX, 178);
    }

    // Draw 4 Columns (Equal Height, 100% Complete Content)
    measuredCols.forEach((colData, idx) => {
        const { tier, nameLines, tagLines, measuredItems } = colData;
        const pal = ACCENT_PALETTES[tier.accent] || ACCENT_PALETTES.indigo;
        const x = padX + idx * (colW + colGap);
        const y = topY;

        drawRoundedRect(ctx, x, y, colW, maxColH, 24);
        ctx.fillStyle = tier.type === 'master_biller' ? 'rgba(30, 27, 75, 0.86)' : 'rgba(15, 23, 42, 0.84)';
        ctx.fill();
        ctx.strokeStyle = pal.border;
        ctx.lineWidth = tier.type === 'master_biller' ? 2.6 : 1.8;
        ctx.stroke();

        // Top accent bar
        drawRoundedRect(ctx, x, y, colW, 8, 8);
        ctx.fillStyle = pal.primary;
        ctx.fill();

        // Level Badge
        let cy = y + 26;
        const badgeText = tier.type === 'master_biller' ? `LEVEL ${tier.rank || idx + 1} • TERTINGGI` : `LEVEL ${tier.rank || idx + 1}`;
        ctx.font = `800 13.5px ${FONT_SANS}`;
        const bw = ctx.measureText(badgeText).width + 24;
        drawRoundedRect(ctx, x + 20, cy, bw, 28, 14);
        ctx.fillStyle = pal.softBg;
        ctx.fill();
        ctx.fillStyle = pal.text;
        ctx.fillText(badgeText, x + 32, cy + 19);
        cy += 44;

        // Tier Name
        ctx.font = `900 26px ${FONT_SANS}`;
        ctx.fillStyle = '#ffffff';
        nameLines.forEach((nl, ni) => {
            ctx.fillText(nl, x + 20, cy + 16 + ni * 32);
        });
        cy += nameLines.length * 32 + 6;

        // Tagline
        ctx.font = `500 14.5px ${FONT_SANS}`;
        ctx.fillStyle = '#94a3b8';
        tagLines.forEach((tl, ti) => {
            ctx.fillText(tl, x + 20, cy + 12 + ti * 19);
        });
        cy += tagLines.length * 19 + 16;

        // Hero Min Deposit Pill
        const heroPillH = tier.repeat_min_deposit_formatted ? 84 : 64;
        drawRoundedRect(ctx, x + 20, cy, cardInnerW, heroPillH, 14);
        ctx.fillStyle = pal.softBg;
        ctx.fill();
        ctx.strokeStyle = pal.border;
        ctx.lineWidth = 1.4;
        ctx.stroke();

        ctx.font = `800 13px ${FONT_SANS}`;
        ctx.fillStyle = pal.text;
        ctx.fillText('MINIMAL MODAL AWAL', x + 34, cy + 23);
        ctx.font = `900 25px ${FONT_MONO}`;
        ctx.fillStyle = '#ffffff';
        ctx.fillText(tier.min_deposit_formatted || '-', x + 34, cy + 52);
        if (tier.repeat_min_deposit_formatted) {
            ctx.font = `700 13.5px ${FONT_SANS}`;
            ctx.fillStyle = '#fde68a';
            ctx.fillText(`Selanjutnya min. ${tier.repeat_min_deposit_formatted}`, x + 34, cy + 73);
        }
        cy += heroPillH + 16;

        // Draw ALL Benefit Item Cards (zero truncation)
        measuredItems.forEach(({ tLines, vLines, dLines, h }) => {
            drawRoundedRect(ctx, x + 20, cy, cardInnerW, h, 15);
            ctx.fillStyle = 'rgba(255, 255, 255, 0.045)';
            ctx.fill();
            ctx.strokeStyle = 'rgba(148, 163, 184, 0.18)';
            ctx.lineWidth = 1;
            ctx.stroke();

            let iy = cy + 26;
            ctx.font = `800 13px ${FONT_SANS}`;
            ctx.fillStyle = '#94a3b8';
            tLines.forEach((tl, ti) => {
                ctx.fillText(tl, x + 34, iy + ti * 17);
            });
            iy += tLines.length * 17 + 10;

            ctx.font = `900 19px ${FONT_SANS}`;
            ctx.fillStyle = pal.text;
            vLines.forEach((vl, vi) => {
                ctx.fillText(vl, x + 34, iy + vi * 24);
            });
            iy += vLines.length * 24 + 4;

            ctx.font = `500 14.5px ${FONT_SANS}`;
            ctx.fillStyle = '#e2e8f0';
            dLines.forEach((dl, di) => {
                ctx.fillText(dl, x + 34, iy + di * 19);
            });

            cy += h + 12;
        });
    });

    // Bottom Footer Strip
    const fy = height - 74;
    ctx.font = `700 19px ${FONT_SANS}`;
    ctx.fillStyle = '#e2e8f0';
    const footLeft = [];
    if (partnerName) footLeft.push(`Mitra: ${partnerName}`);
    if (referralCode) footLeft.push(`Kode Referral: ${referralCode}`);
    if (contactWa) footLeft.push(`Hubungi WA: ${contactWa}`);
    ctx.fillText(
        footLeft.length > 0 ? footLeft.join('   •   ') : 'Daftar mandiri atau hubungi Admin untuk aktivasi & upgrade jenjang kemitraan Anda.',
        padX,
        fy
    );

    ctx.font = `600 16px ${FONT_MONO}`;
    ctx.fillStyle = '#94a3b8';
    const dateStr = new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
    const rightTxt = `Update Resmi: ${dateStr}`;
    const rw = ctx.measureText(rightTxt).width;
    ctx.fillText(rightTxt, width - padX - rw, fy);

    triggerDownload(canvas, 'banner-keuntungan-4-jenjang-mitra.png');
}
