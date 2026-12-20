import { generateQrDataUrl } from './partnerCredentialCard';

/**
 * Generator Banner Promosi Cetak Mitra (Reseller / Biller / Biller+Reseller / Master Biller).
 *
 * - Memakai background resmi unggu-putih (/images/partner-promo-banner-bg.jpg) dengan fallback vektor presisi.
 * - Kanvas logis 3600 x 1200 (rasio spanduk standar 3:1), ekspor cetak Ultra-HD 9000 x 3000 px (300x100 cm).
 * - Seluruh konten (logo perusahaan, nama konter, identitas, kontak, QR verifikasi, layanan, daftar harga voucher
 *   & paket internet) menyesuaikan otomatis dengan status kemitraan & data live di portal.
 */

export const PARTNER_PROMO_BG_URL = '/images/partner-promo-banner-bg.jpg';
export const BANNER_BASE_W = 3600;
export const BANNER_BASE_H = 1200;
export const BANNER_PRINT_SCALE = 2.5; // 9000 x 3000 px (Ultra HD Print Ready)

const FONT = 'Inter, "Segoe UI", "Helvetica Neue", Arial, sans-serif';
const FONT_MONO = 'Consolas, "SFMono-Regular", ui-monospace, monospace';

const C = {
    deep: '#2e0657',
    royal: '#5b0aa8',
    vivid: '#8b17f0',
    fuchsia: '#c026d3',
    lilac: '#e9d5ff',
    gold: '#fbbf24',
    goldDeep: '#f59e0b',
    ink: '#21053b',
    mutedInk: '#5b4b8a',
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

function rupiah(n) {
    return 'Rp ' + Number(n || 0).toLocaleString('id-ID');
}

function rupiahCompact(n) {
    const val = Number(n || 0);
    if (val >= 1000 && val % 1000 === 0 && val < 1000000) {
        return 'Rp ' + (val / 1000) + 'rb';
    }
    return rupiah(val);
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

export function resolveBannerCopy(credential) {
    const promo = credential?.promo_banner || {};
    const type = credential?.partner_type || 'reseller';
    const canV = Boolean(promo.can_sell_vouchers ?? credential?.can_sell_vouchers);
    const canB = Boolean(promo.can_pay_bills ?? credential?.can_pay_bills);
    const isMaster = Boolean(promo.is_master ?? credential?.is_master);

    let eyebrow = 'AGEN RESMI VOUCHER WIFI HOTSPOT';
    let headline = ['SEDIA VOUCHER WIFI', 'CEPAT & TERJANGKAU'];
    let sub = 'Koneksi internet kencang & stabil untuk HP, laptop, sekolah, maupun usaha. Beli voucher langsung di sini!';

    if (isMaster || type === 'master_biller') {
        eyebrow = 'MASTER BILLER & DISTRIBUTOR RESMI';
        headline = ['PUSAT VOUCHER WIFI', '& BAYAR TAGIHAN'];
        sub = 'Layanan lengkap: voucher WiFi hotspot, loket resmi bayar tagihan internet, pasang WiFi baru, & pendaftaran mitra loket.';
    } else if (canV && canB) {
        eyebrow = 'LOKET RESMI & AGEN VOUCHER WIFI';
        headline = ['VOUCHER WIFI &', 'BAYAR TAGIHAN'];
        sub = 'Beli voucher hotspot & bayar tagihan internet bulanan cukup di satu konter — proses instan, aman, & struk resmi.';
    } else if (canB && !canV) {
        eyebrow = 'LOKET PEMBAYARAN TAGIHAN RESMI';
        headline = ['BAYAR TAGIHAN', 'INTERNET DI SINI'];
        sub = 'Loket resmi pembayaran tagihan internet bulanan: transaksi real-time, internet aktif seketika, dilengkapi bukti struk sah.';
    }

    const services = [];
    if (canV) services.push('Voucher WiFi Hotspot');
    if (canB) services.push('Bayar Tagihan Bulanan');
    if (canB) services.push('Buka Isolir Otomatis');
    services.push('Daftar Pasang Baru');
    if (isMaster) services.push('Daftar Sub-Reseller');

    return { eyebrow, headline, sub, services, canV, canB, isMaster };
}

function drawFallbackBackground(ctx, W, H) {
    const base = ctx.createLinearGradient(0, 0, 0, H);
    base.addColorStop(0, '#46068a');
    base.addColorStop(0.55, '#5b0aaf');
    base.addColorStop(1, '#7910dc');
    ctx.fillStyle = base;
    ctx.fillRect(0, 0, W, H);

    const glow = ctx.createRadialGradient(W * 0.5, H * 0.88, 40, W * 0.5, H * 0.72, W * 0.52);
    glow.addColorStop(0, 'rgba(162, 52, 255, 0.75)');
    glow.addColorStop(1, 'rgba(60, 5, 120, 0)');
    ctx.fillStyle = glow;
    ctx.fillRect(0, 0, W, H);

    // Top-right diagonal lines
    ctx.save();
    ctx.beginPath();
    ctx.moveTo(W * 0.87, 0);
    ctx.lineTo(W, 0);
    ctx.lineTo(W, H * 0.36);
    ctx.closePath();
    ctx.clip();
    ctx.strokeStyle = 'rgba(216, 180, 254, 0.45)';
    ctx.lineWidth = 3;
    for (let i = 0; i < 20; i++) {
        const x = W * 0.87 + i * 26;
        ctx.beginPath();
        ctx.moveTo(x, 0);
        ctx.lineTo(x + H * 0.4, H * 0.4);
        ctx.stroke();
    }
    ctx.restore();

    // Bottom sweeping white curve
    ctx.beginPath();
    ctx.moveTo(0, H * 0.86);
    ctx.bezierCurveTo(W * 0.25, H * 0.99, W * 0.72, H * 0.99, W, H * 0.72);
    ctx.lineTo(W, H);
    ctx.lineTo(0, H);
    ctx.closePath();
    ctx.fillStyle = '#f8f5ff';
    ctx.fill();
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

function iconWifi(ctx, cx, cy, s, color) {
    ctx.save();
    ctx.strokeStyle = color;
    ctx.fillStyle = color;
    ctx.lineCap = 'round';
    ctx.lineWidth = s * 0.13;
    [0.95, 0.62, 0.30].forEach((k) => {
        ctx.beginPath();
        ctx.arc(cx, cy + s * 0.35, s * k * 0.75, Math.PI * 1.22, Math.PI * 1.78);
        ctx.stroke();
    });
    ctx.beginPath();
    ctx.arc(cx, cy + s * 0.35, s * 0.08, 0, Math.PI * 2);
    ctx.fill();
    ctx.restore();
}

function iconPhone(ctx, cx, cy, r) {
    ctx.beginPath();
    ctx.arc(cx, cy, r, 0, Math.PI * 2);
    ctx.fillStyle = '#16a34a';
    ctx.fill();
    ctx.strokeStyle = 'rgba(255,255,255,0.45)';
    ctx.lineWidth = 3;
    ctx.stroke();

    // Crisp classic handset silhouette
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
    const promo = credential.promo_banner || {};
    const copy = resolveBannerCopy(credential);
    const vouchers = Array.isArray(promo.vouchers) ? promo.vouchers : [];
    const packages = Array.isArray(promo.packages) ? promo.packages : [];

    const [bgImg, logoImg, qrUrl] = await Promise.all([
        loadImage(customAssets.bgSrc || PARTNER_PROMO_BG_URL),
        loadImage(customAssets.logoSrc || company.logo_url || '/images/logo-viruzs-app.png'),
        generateQrDataUrl(credential.verify_url, 600),
    ]);
    const qrImg = await loadImage(qrUrl);

    if (bgImg) {
        ctx.drawImage(bgImg, 0, 0, W, H);
        // Very subtle uniform depth scrim in center-top so bright text stays ultra crisp for print
        const scrim = ctx.createLinearGradient(0, 0, 0, H * 0.85);
        scrim.addColorStop(0, 'rgba(24, 3, 52, 0.22)');
        scrim.addColorStop(0.5, 'rgba(24, 3, 52, 0.14)');
        scrim.addColorStop(1, 'rgba(24, 3, 52, 0.0)');
        ctx.fillStyle = scrim;
        ctx.fillRect(0, 0, W, H);
    } else {
        drawFallbackBackground(ctx, W, H);
    }

    const M = 115;

    /* ── 1. TOP CORPORATE & OUTLET HEADER BAR (y = 54 .. 238) ── */
    const logoBoxY = 58;
    const logoBoxH = 138;
    let logoBoxW = 420;
    if (logoImg) {
        const ratio = logoImg.width / Math.max(1, logoImg.height);
        logoBoxW = Math.min(540, Math.max(240, (logoBoxH - 40) * ratio + 68));
    }

    ctx.save();
    ctx.shadowColor = 'rgba(18, 2, 42, 0.40)';
    ctx.shadowBlur = 28;
    ctx.shadowOffsetY = 10;
    rr(ctx, M, logoBoxY, logoBoxW, logoBoxH, 30);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.98)';
    ctx.fill();
    ctx.restore();

    if (logoImg) {
        const s = Math.min((logoBoxW - 56) / logoImg.width, (logoBoxH - 36) / logoImg.height);
        const lw = logoImg.width * s;
        const lh = logoImg.height * s;
        ctx.drawImage(logoImg, M + (logoBoxW - lw) / 2, logoBoxY + (logoBoxH - lh) / 2, lw, lh);
    } else {
        ctx.font = `900 58px ${FONT}`;
        ctx.fillStyle = C.royal;
        ctx.textAlign = 'center';
        ctx.fillText('VGC', M + logoBoxW / 2, logoBoxY + 90);
        ctx.textAlign = 'left';
    }

    // Gold Status Badge & Company Registration next to logo
    const badgeX = M + logoBoxW + 32;
    const tierText = `MITRA RESMI • ${String(credential.partner_label || 'Mitra').toUpperCase()}`;
    ctx.font = `900 30px ${FONT}`;
    const tierW = Math.min(760, ctx.measureText(tierText).width + 82);
    rr(ctx, badgeX, logoBoxY + 14, tierW, 56, 28);
    const tg = ctx.createLinearGradient(badgeX, 0, badgeX + tierW, 0);
    tg.addColorStop(0, '#fde047');
    tg.addColorStop(1, C.goldDeep);
    ctx.fillStyle = tg;
    ctx.fill();
    iconCheck(ctx, badgeX + 30, logoBoxY + 42, 17, C.ink, C.gold);
    ctx.fillStyle = C.ink;
    ctx.fillText(truncate(ctx, tierText, tierW - 80), badgeX + 56, logoBoxY + 52);

    ctx.font = `700 27px ${FONT}`;
    ctx.fillStyle = 'rgba(255, 255, 255, 0.92)';
    const compLine = company.name ? `Mitra Resmi ${company.name}` : 'PT VIRUZS GLOBAL CONNECTION';
    ctx.fillText(truncate(ctx, compLine, 820), badgeX + 4, logoBoxY + 114);

    // Far-right QR Verification Box
    const qrBoxSize = 166;
    const qrCardW = 194;
    const qrCardH = 210;
    const qrCardX = W - M - qrCardW;
    const qrCardY = 48;
    ctx.save();
    ctx.shadowColor = 'rgba(18, 2, 42, 0.42)';
    ctx.shadowBlur = 24;
    rr(ctx, qrCardX, qrCardY, qrCardW, qrCardH, 24);
    ctx.fillStyle = '#ffffff';
    ctx.fill();
    ctx.restore();
    if (qrImg) {
        ctx.drawImage(qrImg, qrCardX + (qrCardW - qrBoxSize) / 2, qrCardY + 12, qrBoxSize, qrBoxSize);
    }
    const qrLabel = 'SCAN CEK MITRA';
    fitText(ctx, qrLabel, qrCardW - 24, 900, 16, 11);
    ctx.fillStyle = C.royal;
    ctx.textAlign = 'center';
    ctx.fillText(qrLabel, qrCardX + qrCardW / 2, qrCardY + qrCardH - 14);
    ctx.textAlign = 'left';

    // Outlet Identity Lockup (aligned right, next to QR)
    const idRight = qrCardX - 42;
    const maxOutletW = Math.max(480, idRight - (badgeX + 760) + 120);
    const outletName = String(credential.outlet_name || credential.full_name || 'KONTER MITRA').toUpperCase();
    ctx.textAlign = 'right';
    ctx.font = `800 25px ${FONT}`;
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

    /* ── 2. LEFT COLUMN: HERO COPY, LAYANAN & KONTAK KONTER ── */
    const leftX = M;
    const leftW = 1280;
    let y = 278;

    // Eyebrow pill
    ctx.font = `900 29px ${FONT}`;
    const ebW = Math.min(leftW, ctx.measureText(copy.eyebrow).width + 58);
    rr(ctx, leftX, y, ebW, 54, 27);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.16)';
    ctx.fill();
    ctx.strokeStyle = 'rgba(253, 224, 71, 0.55)';
    ctx.lineWidth = 2;
    ctx.stroke();
    ctx.fillStyle = '#fde047';
    ctx.fillText(truncate(ctx, copy.eyebrow, ebW - 50), leftX + 29, y + 38);
    y += 76;

    // Big 2-line Headline
    const hSize = Math.min(
        fitText(ctx, copy.headline[0], leftW, 900, 114, 62),
        fitText(ctx, copy.headline[1], leftW, 900, 114, 62)
    );
    ctx.font = `900 ${hSize}px ${FONT}`;
    ctx.save();
    ctx.shadowColor = 'rgba(18, 2, 42, 0.45)';
    ctx.shadowBlur = 20;
    ctx.fillStyle = '#ffffff';
    ctx.fillText(copy.headline[0], leftX, y + hSize * 0.90);
    const hg = ctx.createLinearGradient(leftX, 0, leftX + leftW, 0);
    hg.addColorStop(0, '#fef08a');
    hg.addColorStop(1, '#f59e0b');
    ctx.fillStyle = hg;
    ctx.fillText(copy.headline[1], leftX, y + hSize * 0.90 + hSize * 1.05);
    ctx.restore();
    y += hSize * 2.02 + 22;

    // Subtitle (2 lines max)
    ctx.font = `600 30px ${FONT}`;
    ctx.fillStyle = 'rgba(255, 255, 255, 0.92)';
    const subLines = wrap(ctx, copy.sub, leftW - 20, 2);
    subLines.forEach((line, i) => ctx.fillText(line, leftX, y + 30 + i * 42));
    y += subLines.length * 42 + 30;

    // Service Chips
    let cx = leftX;
    let cy = y;
    ctx.font = `800 26px ${FONT}`;
    copy.services.forEach((svc) => {
        const w = ctx.measureText(svc).width + 82;
        if (cx + w > leftX + leftW) {
            cx = leftX;
            cy += 68;
        }
        rr(ctx, cx, cy, w, 54, 27);
        ctx.fillStyle = 'rgba(255, 255, 255, 0.96)';
        ctx.fill();
        iconCheck(ctx, cx + 28, cy + 27, 15, '#16a34a', '#ffffff');
        ctx.fillStyle = C.ink;
        ctx.fillText(svc, cx + 52, cy + 36);
        cx += w + 14;
    });
    y = cy + 54 + 34;

    // Partner Contact & Location Card
    const phone = String(credential.phone || '-');
    const contactH = 126;
    const contactY = Math.min(Math.max(y, 855), 885);
    ctx.save();
    ctx.shadowColor = 'rgba(18, 2, 42, 0.35)';
    ctx.shadowBlur = 24;
    rr(ctx, leftX, contactY, leftW, contactH, 28);
    ctx.fillStyle = 'rgba(22, 4, 48, 0.56)';
    ctx.fill();
    ctx.restore();
    rr(ctx, leftX, contactY, leftW, contactH, 28);
    ctx.strokeStyle = 'rgba(233, 213, 255, 0.35)';
    ctx.lineWidth = 2;
    ctx.stroke();

    iconPhone(ctx, leftX + 60, contactY + contactH / 2, 36);
    ctx.font = `800 21px ${FONT}`;
    ctx.fillStyle = '#e9d5ff';
    ctx.fillText('HUBUNGI / WHATSAPP RESMI KONTER', leftX + 116, contactY + 42);

    ctx.font = `900 42px ${FONT}`;
    ctx.fillStyle = '#ffffff';
    ctx.fillText(phone, leftX + 116, contactY + 94);
    const phoneW = ctx.measureText(phone).width;

    const areaText = [credential.address, credential.area_name]
        .filter((v) => v && v !== '-' && v !== 'Wilayah Operasional Resmi')
        .join(' • ') || credential.area_name || 'Wilayah Layanan Resmi';
    const addrX = leftX + 116 + phoneW + 34;
    const addrMaxW = leftX + leftW - addrX - 28;
    if (addrMaxW > 180) {
        ctx.font = `700 24px ${FONT}`;
        ctx.fillStyle = '#fde68a';
        ctx.fillText(truncate(ctx, `Lokasi: ${areaText}`, addrMaxW), addrX, contactY + 90);
    }

    /* ── 3. RIGHT COLUMN: DYNAMIC PRODUCTS ACCORDING TO PARTNER STATUS ── */
    const rightX = 1480;
    const rightW = W - M - rightX; // 2005 px
    const topY = 278;
    const bottomY = 930; // aman di atas lengkung putih kanan bawah (whiteY @ 80% = 1019, @ 95% = 858)
    const showVouchers = copy.canV && vouchers.length > 0;
    const showBillPanel = !showVouchers && copy.canB;
    const pkgList = packages.slice(0, 4);
    const showPackages = pkgList.length > 0;

    const drawGlassPanel = (x, py, w, h) => {
        ctx.save();
        ctx.shadowColor = 'rgba(18, 2, 42, 0.36)';
        ctx.shadowBlur = 32;
        ctx.shadowOffsetY = 12;
        rr(ctx, x, py, w, h, 30);
        ctx.fillStyle = 'rgba(255, 255, 255, 0.13)';
        ctx.fill();
        ctx.restore();
        rr(ctx, x, py, w, h, 30);
        ctx.strokeStyle = 'rgba(255, 255, 255, 0.32)';
        ctx.lineWidth = 2;
        ctx.stroke();
    };

    const drawPanelHeader = (x, py, title, sub) => {
        ctx.font = `900 32px ${FONT}`;
        ctx.fillStyle = '#ffffff';
        ctx.fillText(title, x, py);
        if (sub) {
            const tw = ctx.measureText(title).width;
            ctx.font = `700 22px ${FONT}`;
            ctx.fillStyle = '#fde68a';
            ctx.fillText(sub, x + tw + 22, py - 2);
        }
    };

    const gap = 20;
    const totalH = bottomY - topY; // 652 px
    let vH = 0;
    let pH = 0;
    if ((showVouchers || showBillPanel) && showPackages) {
        vH = Math.round(totalH * 0.60); // 391 px
        pH = totalH - vH - gap; // 241 px
    } else if (showVouchers || showBillPanel) {
        vH = totalH;
    } else if (showPackages) {
        pH = totalH;
    }

    // 3A. VOUCHER HOTSPOT GRID
    if (showVouchers) {
        drawGlassPanel(rightX, topY, rightW, vH);
        drawPanelHeader(rightX + 34, topY + 52, 'DAFTAR HARGA VOUCHER WIFI HOTSPOT', 'Praktis • Tinggal Konek & Login');

        const list = vouchers.slice(0, 10);
        const cols = list.length <= 4 ? list.length : Math.ceil(list.length / 2);
        const rows = list.length <= 4 ? 1 : 2;
        const gx = 16;
        const gy = 16;
        const areaX = rightX + 30;
        const areaY = topY + 74;
        const areaW = rightW - 60;
        const areaH = vH - 74 - 24;
        const cw = (areaW - gx * (cols - 1)) / cols;
        const ch = (areaH - gy * (rows - 1)) / rows;

        list.forEach((v, i) => {
            const col = i % cols;
            const row = Math.floor(i / cols);
            const x = areaX + col * (cw + gx);
            const yy = areaY + row * (ch + gy);

            rr(ctx, x, yy, cw, ch, 22);
            ctx.fillStyle = '#ffffff';
            ctx.fill();

            // Top purple gradient accent strip
            ctx.save();
            rr(ctx, x, yy, cw, ch, 22);
            ctx.clip();
            const ag = ctx.createLinearGradient(x, yy, x + cw, yy);
            ag.addColorStop(0, C.vivid);
            ag.addColorStop(1, C.fuchsia);
            ctx.fillStyle = ag;
            ctx.fillRect(x, yy, cw, 8);
            ctx.restore();

            iconWifi(ctx, x + cw - 36, yy + 38, Math.min(34, ch * 0.24), 'rgba(139, 23, 240, 0.30)');

            // Safe 3-band vertical stacking inside voucher card (never overlaps!)
            const durText = v.duration_label || '-';
            const durSize = fitText(ctx, durText, cw - 78, 900, Math.min(44, ch * 0.28), 22);
            ctx.fillStyle = C.ink;
            ctx.fillText(durText, x + 20, yy + 20 + durSize * 0.92);

            const nameSize = Math.min(20, Math.max(15, ch * 0.135));
            ctx.font = `700 ${nameSize}px ${FONT}`;
            ctx.fillStyle = C.mutedInk;
            ctx.fillText(truncate(ctx, v.name, cw - 40), x + 20, yy + 20 + durSize + nameSize * 1.15);

            const priceH = Math.min(54, Math.max(40, ch * 0.32));
            const py = yy + ch - priceH - 12;
            rr(ctx, x + 14, py, cw - 28, priceH, priceH / 2);
            const pg = ctx.createLinearGradient(x, py, x + cw, py);
            pg.addColorStop(0, C.royal);
            pg.addColorStop(1, C.vivid);
            ctx.fillStyle = pg;
            ctx.fill();

            ctx.textAlign = 'center';
            const pText = rupiah(v.price);
            fitText(ctx, pText, cw - 56, 900, priceH * 0.56, 16);
            ctx.fillStyle = '#ffffff';
            ctx.fillText(pText, x + cw / 2, py + priceH * 0.68);
            ctx.textAlign = 'left';
        });
    } else if (showBillPanel) {
        // 3B. BILLER-ONLY OFFICIAL PAYMENT COUNTER PANEL
        drawGlassPanel(rightX, topY, rightW, vH);
        drawPanelHeader(rightX + 34, topY + 52, 'LAYANAN LOKET PEMBAYARAN RESMI', 'Cepat • Aman • Struk Sah');
        const items = [
            ['Bayar Tagihan Bulanan', 'Cukup sebutkan nama atau ID pelanggan'],
            ['Buka Isolir Otomatis', 'Internet langsung menyala setelah lunas'],
            ['Bukti Struk Resmi', 'Tercatat real-time di sistem perusahaan'],
            ['Terima Titipan & Daftar Baru', 'Bisa daftar pasang WiFi rumah di sini'],
        ];
        const areaX = rightX + 30;
        const areaY = topY + 76;
        const cw = (rightW - 60 - 18) / 2;
        const ch = (vH - 76 - 24 - 18) / 2;
        items.forEach(([t, d], i) => {
            const x = areaX + (i % 2) * (cw + 18);
            const yy = areaY + Math.floor(i / 2) * (ch + 18);
            rr(ctx, x, yy, cw, ch, 22);
            ctx.fillStyle = '#ffffff';
            ctx.fill();
            iconCheck(ctx, x + 48, yy + ch / 2, 26, C.vivid, '#ffffff');
            ctx.font = `900 ${Math.min(34, ch * 0.28)}px ${FONT}`;
            ctx.fillStyle = C.ink;
            ctx.fillText(truncate(ctx, t, cw - 110), x + 94, yy + ch / 2 - 4);
            ctx.font = `600 ${Math.min(23, ch * 0.18)}px ${FONT}`;
            ctx.fillStyle = C.mutedInk;
            ctx.fillText(truncate(ctx, d, cw - 110), x + 94, yy + ch / 2 + 30);
        });
    }

    // 3C. PASANG BARU INTERNET RUMAH (FIBER / PPPOE PACKAGES)
    if (showPackages) {
        const py0 = topY + (vH ? vH + gap : 0);
        drawGlassPanel(rightX, py0, rightW, pH);
        drawPanelHeader(rightX + 34, py0 + 50, 'PASANG BARU INTERNET RUMAH (FIBER)', 'Unlimited Tanpa FUP • Daftar di Konter Ini');

        const n = pkgList.length;
        const gx = 18;
        const areaX = rightX + 30;
        const areaY = py0 + 70;
        const areaW = rightW - 60;
        const areaH = pH - 70 - 22;
        const cw = (areaW - gx * (n - 1)) / n;

        pkgList.forEach((p, i) => {
            const x = areaX + i * (cw + gx);
            rr(ctx, x, areaY, cw, areaH, 22);
            const bg = ctx.createLinearGradient(x, areaY, x + cw, areaY + areaH);
            bg.addColorStop(0, '#fffdf5');
            bg.addColorStop(1, '#ffffff');
            ctx.fillStyle = bg;
            ctx.fill();
            ctx.strokeStyle = 'rgba(245, 158, 11, 0.55)';
            ctx.lineWidth = 3;
            ctx.stroke();

            // Speed number + Mbps
            const speed = p.speed_mbps ? `${p.speed_mbps}` : '—';
            const spSize = Math.min(64, areaH * 0.38);
            ctx.font = `900 ${spSize}px ${FONT}`;
            ctx.fillStyle = C.royal;
            ctx.fillText(speed, x + 22, areaY + 14 + spSize * 0.88);
            const sw = ctx.measureText(speed).width;
            ctx.font = `900 ${Math.round(spSize * 0.38)}px ${FONT}`;
            ctx.fillStyle = C.vivid;
            ctx.fillText('Mbps', x + 22 + sw + 8, areaY + 14 + spSize * 0.88);

            // Install / Promo Pill at top right
            const tagText = p.is_promo
                ? 'PROMO'
                : (Number(p.installation_fee || 0) <= 0 ? 'GRATIS PASANG' : `PASANG ${rupiahCompact(p.installation_fee)}`);
            ctx.font = `900 15px ${FONT}`;
            const tagW = Math.min(cw * 0.48, ctx.measureText(tagText).width + 24);
            rr(ctx, x + cw - tagW - 16, areaY + 16, tagW, 30, 15);
            ctx.fillStyle = p.is_promo ? '#ffe4e6' : '#dcfce7';
            ctx.fill();
            ctx.fillStyle = p.is_promo ? '#be123c' : '#15803d';
            ctx.textAlign = 'center';
            ctx.fillText(truncate(ctx, tagText, tagW - 12), x + cw - tagW / 2 - 16, areaY + 36);
            ctx.textAlign = 'left';

            // Package name
            const pNameSize = Math.min(21, Math.max(15, areaH * 0.125));
            ctx.font = `800 ${pNameSize}px ${FONT}`;
            ctx.fillStyle = C.mutedInk;
            ctx.fillText(truncate(ctx, p.name, cw - 44), x + 22, areaY + areaH - 54);

            // Monthly Price
            const priceText = `${rupiah(p.price)} / bln`;
            fitText(ctx, priceText, cw - 44, 900, Math.min(34, areaH * 0.22), 18);
            ctx.fillStyle = C.ink;
            ctx.fillText(priceText, x + 22, areaY + areaH - 18);
        });
    }

    /* ── 4. BOTTOM CORPORATE VERIFICATION RIBBON ── */
    const footerText = [
        company.name || 'PT VIRUZS GLOBAL CONNECTION',
        company.phone ? `Hotline ${company.phone}` : null,
        company.website || null,
        'Scan QR di kanan atas untuk verifikasi Mitra Resmi',
    ].filter(Boolean).join('   •   ');

    ctx.font = `800 25px ${FONT}`;
    const footW = Math.min(W - 440, ctx.measureText(footerText).width + 96);
    const footX = (W - footW) / 2;
    const footY = H - 84;
    ctx.save();
    ctx.shadowColor = 'rgba(24, 3, 52, 0.22)';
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
