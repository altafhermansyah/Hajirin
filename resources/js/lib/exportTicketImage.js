import { generateQrMatrix } from './qr';

const FONT_SANS = "'Plus Jakarta Sans', system-ui, -apple-system, 'Segoe UI', sans-serif";
const FONT_MONO = "ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace";

function drawRoundedRect(ctx, x, y, w, h, r) {
    const radius = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + radius, y);
    ctx.lineTo(x + w - radius, y);
    ctx.quadraticCurveTo(x + w, y, x + w, y + radius);
    ctx.lineTo(x + w, y + h - radius);
    ctx.quadraticCurveTo(x + w, y + h, x + w - radius, y + h);
    ctx.lineTo(x + radius, y + h);
    ctx.quadraticCurveTo(x, y + h, x, y + h - radius);
    ctx.lineTo(x, y + radius);
    ctx.quadraticCurveTo(x, y, x + radius, y);
    ctx.closePath();
}

function wrapText(ctx, text, maxWidth, maxLines = 2) {
    const safe = String(text || '').trim();
    if (!safe) return [''];
    const words = safe.split(/\s+/);
    const lines = [];
    let current = '';

    for (let i = 0; i < words.length; i++) {
        const candidate = current ? `${current} ${words[i]}` : words[i];
        if (ctx.measureText(candidate).width <= maxWidth) {
            current = candidate;
        } else {
            if (current) {
                lines.push(current);
                if (lines.length === maxLines) {
                    const last = lines[maxLines - 1];
                    lines[maxLines - 1] = truncateText(ctx, `${last}...`, maxWidth);
                    return lines;
                }
            }
            current = words[i];
        }
    }

    if (current) {
        if (lines.length < maxLines) {
            lines.push(truncateText(ctx, current, maxWidth));
        }
    }

    return lines;
}

function truncateText(ctx, text, maxWidth) {
    const safe = String(text || '');
    if (ctx.measureText(safe).width <= maxWidth) return safe;
    let out = safe;
    while (out.length > 1 && ctx.measureText(`${out}...`).width > maxWidth) {
        out = out.slice(0, -1);
    }
    return `${out}...`;
}

function drawPill(ctx, x, y, label, { bg, border, color, font }) {
    ctx.font = font;
    const textWidth = ctx.measureText(label).width;
    const padX = 10;
    const h = 24;
    const w = textWidth + padX * 2;

    drawRoundedRect(ctx, x, y, w, h, 999);
    ctx.fillStyle = bg;
    ctx.fill();
    if (border) {
        ctx.strokeStyle = border;
        ctx.lineWidth = 1;
        ctx.stroke();
    }

    ctx.fillStyle = color;
    ctx.textBaseline = 'middle';
    ctx.fillText(label, x + padX, y + h / 2 + 0.5);

    return w;
}

function loadImage(src) {
    return new Promise((resolve) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = src;
    });
}

function drawQrOnCanvas(ctx, value, x, y, size) {
    let matrix;
    try {
        matrix = generateQrMatrix(String(value || ''));
    } catch {
        matrix = generateQrMatrix(String(value || '').slice(0, 100));
    }

    const quietZone = 3;
    const totalModules = matrix.size + quietZone * 2;
    const moduleSize = size / totalModules;

    ctx.fillStyle = '#FFFFFF';
    ctx.fillRect(x, y, size, size);

    ctx.fillStyle = '#0F172A';
    for (let r = 0; r < matrix.size; r++) {
        for (let c = 0; c < matrix.size; c++) {
            if (matrix.modules[r][c] === 1) {
                const mx = x + (c + quietZone) * moduleSize;
                const my = y + (r + quietZone) * moduleSize;
                ctx.fillRect(mx, my, Math.ceil(moduleSize), Math.ceil(moduleSize));
            }
        }
    }
}

/**
 * Merender kartu e-tiket Hajirin dalam bentuk boarding pass perforasi resolusi tinggi (2x Retina)
 * dan mengunduhnya sebagai file PNG atau JPG.
 */
export async function downloadTicketImage({
    ticket,
    event,
    order,
    totalTickets = 1,
    format = 'png',
}) {
    if (typeof document === 'undefined' || !ticket?.ticketCode) return;

    if (document.fonts?.ready) {
        try {
            await document.fonts.ready;
        } catch {
            // Lanjutkan dengan font sistem jika font web belum siap
        }
    }

    const logoImg = await loadImage('/hajirin_icon.svg');

    const width = 1040;
    const height = 436;
    const scale = 2;

    const canvas = document.createElement('canvas');
    canvas.width = width * scale;
    canvas.height = height * scale;

    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    ctx.scale(scale, scale);

    const outerBg = '#F1F5F9';
    ctx.fillStyle = outerBg;
    ctx.fillRect(0, 0, width, height);

    const cardX = 28;
    const cardY = 28;
    const cardW = width - 56;
    const cardH = height - 56;
    const stubW = 316;
    const stubX = cardX + cardW - stubW;
    const notchRadius = 15;

    const isActive = ticket.status === 'ACTIVE' && !ticket.isTransferredOut;
    const isPendingTransfer = Boolean(ticket.pendingTransfer);
    const accentColor = isPendingTransfer ? '#F59E0B' : isActive ? '#1D4ED8' : '#94A3B8';

    const statusBadge = ticket.isTransferredOut
        ? { label: 'Telah Ditransfer', bg: '#F1F5F9', border: '#CBD5E1', color: '#475569' }
        : isPendingTransfer
          ? { label: 'Menunggu Klaim', bg: '#FFFBEB', border: '#FDE68A', color: '#B45309' }
          : isActive
            ? { label: 'Aktif (Siap Digunakan)', bg: '#ECFDF5', border: '#A7F3D0', color: '#047857' }
            : ticket.status === 'CANCELLED'
              ? { label: 'Dibatalkan', bg: '#FFF1F2', border: '#FECDD3', color: '#BE123C' }
              : { label: 'Sudah Digunakan', bg: '#F1F5F9', border: '#CBD5E1', color: '#475569' };

    // Bayangan lembut kartu
    ctx.save();
    ctx.shadowColor = 'rgba(15, 23, 42, 0.10)';
    ctx.shadowBlur = 24;
    ctx.shadowOffsetY = 8;
    drawRoundedRect(ctx, cardX, cardY, cardW, cardH, 18);
    ctx.fillStyle = '#FFFFFF';
    ctx.fill();
    ctx.restore();

    // Clip isi kartu agar strip aksen & panel stub rapi mengikuti sudut membulat
    ctx.save();
    drawRoundedRect(ctx, cardX, cardY, cardW, cardH, 18);
    ctx.clip();

    // Panel kanan (QR stub) berwarna slate-50 lembut
    ctx.fillStyle = '#F8FAFC';
    ctx.fillRect(stubX, cardY, stubW, cardH);

    // Strip aksen 7px di tepi atas kartu
    ctx.fillStyle = accentColor;
    ctx.fillRect(cardX, cardY, cardW, 7);

    // Garis sobekan perforasi vertikal
    ctx.save();
    ctx.beginPath();
    ctx.setLineDash([6, 6]);
    ctx.moveTo(stubX, cardY + 20);
    ctx.lineTo(stubX, cardY + cardH - 20);
    ctx.strokeStyle = '#CBD5E1';
    ctx.lineWidth = 2;
    ctx.stroke();
    ctx.restore();

    // === BAGIAN KIRI (DETAIL TIKET) ===
    const leftX = cardX + 34;
    const leftRightEdge = stubX - 34;
    const leftW = leftRightEdge - leftX;

    // Header baris atas
    const headerY = cardY + 28;
    let cursorX = leftX;

    if (logoImg) {
        ctx.drawImage(logoImg, cursorX, headerY + 2, 20, 20);
        cursorX += 27;
    }

    ctx.font = `700 12px ${FONT_SANS}`;
    ctx.fillStyle = '#0D1B2A';
    ctx.textBaseline = 'middle';
    ctx.fillText('HAJIRIN E-TIKET', cursorX, headerY + 12);
    cursorX += ctx.measureText('HAJIRIN E-TIKET').width + 12;

    const numPillW = drawPill(ctx, cursorX, headerY, `#${ticket.ticketNumber} / ${totalTickets}`, {
        bg: '#F1F5F9',
        border: '#E2E8F0',
        color: '#334155',
        font: `600 11px ${FONT_SANS}`,
    });
    cursorX += numPillW + 8;

    const typeLabel = truncateText(ctx, ticket.typeName || 'Tiket', 140);
    drawPill(ctx, cursorX, headerY, typeLabel, {
        bg: '#EFF6FF',
        border: '#BFDBFE',
        color: '#1D4ED8',
        font: `600 11px ${FONT_SANS}`,
    });

    // Badge status di sisi kanan header
    ctx.font = `600 11px ${FONT_SANS}`;
    const statusW = ctx.measureText(statusBadge.label).width + 20;
    drawPill(ctx, leftRightEdge - statusW, headerY, statusBadge.label, {
        bg: statusBadge.bg,
        border: statusBadge.border,
        color: statusBadge.color,
        font: `600 11px ${FONT_SANS}`,
    });

    // Garis pemisah header
    const headerDividerY = headerY + 38;
    ctx.beginPath();
    ctx.moveTo(leftX, headerDividerY);
    ctx.lineTo(leftRightEdge, headerDividerY);
    ctx.strokeStyle = '#F1F5F9';
    ctx.lineWidth = 1.5;
    ctx.stroke();

    // Nama Acara
    ctx.textBaseline = 'top';
    ctx.font = `500 11px ${FONT_SANS}`;
    ctx.fillStyle = '#64748B';
    ctx.fillText('Nama Acara', leftX, headerDividerY + 16);

    ctx.font = `700 21px ${FONT_SANS}`;
    ctx.fillStyle = '#0F172A';
    const titleLines = wrapText(ctx, event?.title || 'Event Hajirin', leftW, 2);
    titleLines.forEach((line, idx) => {
        ctx.fillText(line, leftX, headerDividerY + 34 + idx * 27);
    });

    // Grid 2 kolom: Pemegang Tiket & Waktu/Lokasi
    const infoTopY = headerDividerY + 34 + titleLines.length * 27 + 22;
    const colGap = 24;
    const colW = (leftW - colGap) / 2;

    // Kolom 1: Pemegang Tiket
    ctx.font = `500 11px ${FONT_SANS}`;
    ctx.fillStyle = '#64748B';
    ctx.fillText('Pemegang Tiket', leftX, infoTopY);

    ctx.font = `600 14px ${FONT_SANS}`;
    ctx.fillStyle = '#0F172A';
    ctx.fillText(truncateText(ctx, ticket.attendeeName || '-', colW), leftX, infoTopY + 20);

    ctx.font = `400 12px ${FONT_SANS}`;
    ctx.fillStyle = '#64748B';
    ctx.fillText(truncateText(ctx, ticket.attendeeEmail || '-', colW), leftX, infoTopY + 41);

    // Kolom 2: Waktu & Lokasi
    const col2X = leftX + colW + colGap;
    ctx.font = `500 11px ${FONT_SANS}`;
    ctx.fillStyle = '#64748B';
    ctx.fillText('Waktu & Lokasi', col2X, infoTopY);

    ctx.font = `600 13px ${FONT_SANS}`;
    ctx.fillStyle = '#0F172A';
    const dateLine = [event?.dateFormatted, event?.timeFormatted].filter(Boolean).join(' • ');
    ctx.fillText(truncateText(ctx, dateLine || '-', colW), col2X, infoTopY + 20);

    ctx.font = `400 12px ${FONT_SANS}`;
    ctx.fillStyle = '#64748B';
    const locLine = event?.city
        ? `${event.location || ''} (${event.city})`
        : event?.location || '-';
    ctx.fillText(truncateText(ctx, locLine, colW), col2X, infoTopY + 41);

    // Footer baris bawah
    const footerDividerY = cardY + cardH - 54;
    ctx.beginPath();
    ctx.moveTo(leftX, footerDividerY);
    ctx.lineTo(leftRightEdge, footerDividerY);
    ctx.strokeStyle = '#F1F5F9';
    ctx.lineWidth = 1.5;
    ctx.stroke();

    ctx.textBaseline = 'middle';
    const footerMidY = footerDividerY + 27;

    ctx.font = `400 12px ${FONT_SANS}`;
    ctx.fillStyle = '#64748B';
    const orgPrefix = 'Penyelenggara: ';
    ctx.fillText(orgPrefix, leftX, footerMidY);
    const orgPrefixW = ctx.measureText(orgPrefix).width;

    ctx.font = `600 12px ${FONT_SANS}`;
    ctx.fillStyle = '#334155';
    const orgText = truncateText(ctx, event?.organizer || 'Hajirin', 220);
    ctx.fillText(orgText, leftX + orgPrefixW, footerMidY);

    if (order?.orderReference) {
        const orderX = leftX + orgPrefixW + ctx.measureText(orgText).width + 14;
        ctx.font = `500 11px ${FONT_MONO}`;
        ctx.fillStyle = '#64748B';
        ctx.fillText(`• ${order.orderReference}`, orderX, footerMidY);
    }

    ctx.font = `700 15px ${FONT_SANS}`;
    ctx.fillStyle = '#0F172A';
    const priceText = ticket.formattedPrice || 'Gratis';
    const priceW = ctx.measureText(priceText).width;
    ctx.fillText(priceText, leftRightEdge - priceW, footerMidY);

    // === BAGIAN KANAN (STUB QR CODE) ===
    const stubCenterX = stubX + stubW / 2;
    const qrBoxSize = 188;
    const qrBoxX = stubCenterX - qrBoxSize / 2;
    const qrBoxY = cardY + 34;

    drawRoundedRect(ctx, qrBoxX, qrBoxY, qrBoxSize, qrBoxSize, 14);
    ctx.fillStyle = '#FFFFFF';
    ctx.fill();
    ctx.strokeStyle = '#E2E8F0';
    ctx.lineWidth = 1.5;
    ctx.stroke();

    drawQrOnCanvas(ctx, ticket.ticketCode, qrBoxX + 12, qrBoxY + 12, qrBoxSize - 24);

    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    ctx.font = `500 11px ${FONT_SANS}`;
    ctx.fillStyle = '#475569';
    ctx.fillText('Tunjukkan QR Code ini di gerbang masuk', stubCenterX, qrBoxY + qrBoxSize + 14);

    // Kotak kode e-tiket
    const codeBoxW = stubW - 52;
    const codeBoxH = 52;
    const codeBoxX = stubCenterX - codeBoxW / 2;
    const codeBoxY = qrBoxY + qrBoxSize + 38;

    drawRoundedRect(ctx, codeBoxX, codeBoxY, codeBoxW, codeBoxH, 10);
    ctx.fillStyle = '#FFFFFF';
    ctx.fill();
    ctx.strokeStyle = '#E2E8F0';
    ctx.lineWidth = 1.5;
    ctx.stroke();

    ctx.font = `500 10px ${FONT_SANS}`;
    ctx.fillStyle = '#64748B';
    ctx.fillText('Kode E-Tiket', stubCenterX, codeBoxY + 9);

    ctx.font = `700 13px ${FONT_MONO}`;
    ctx.fillStyle = '#0F172A';
    ctx.fillText(ticket.ticketCode, stubCenterX, codeBoxY + 26);

    ctx.restore();

    // Garis border luar kartu
    drawRoundedRect(ctx, cardX, cardY, cardW, cardH, 18);
    ctx.strokeStyle = '#CBD5E1';
    ctx.lineWidth = 1.5;
    ctx.stroke();

    // Lekukan sobekan setengah lingkaran (atas & bawah pada garis perforasi)
    [cardY, cardY + cardH].forEach((notchY) => {
        ctx.save();
        ctx.beginPath();
        ctx.arc(stubX, notchY, notchRadius, 0, Math.PI * 2);
        ctx.fillStyle = outerBg;
        ctx.fill();
        ctx.strokeStyle = '#CBD5E1';
        ctx.lineWidth = 1.5;
        ctx.stroke();
        ctx.restore();
    });

    const isJpg = format === 'jpg' || format === 'jpeg';
    const mimeType = isJpg ? 'image/jpeg' : 'image/png';
    const ext = isJpg ? 'jpg' : 'png';
    const safeCode = String(ticket.ticketCode).replace(/[^a-zA-Z0-9_-]/g, '');

    const blob = await new Promise((resolve) =>
        canvas.toBlob(resolve, mimeType, isJpg ? 0.95 : undefined)
    );
    if (!blob) return;

    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `e-tiket-${safeCode}.${ext}`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}
