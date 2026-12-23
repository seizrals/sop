import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { jsPDF } from 'jspdf';
import autoTable from 'jspdf-autotable';

const [, , inputPath, outputPath] = process.argv;

if (!inputPath || !outputPath) {
  console.error('Usage: node generate-sop-pdf.mjs <input.json> <output.pdf>');
  process.exit(1);
}

const payload = JSON.parse(fs.readFileSync(inputPath, 'utf8'));

// Cari font Arial di folder proyek terlebih dahulu (agar hasil di hosting Linux
// identik dengan lokal), lalu fallback ke C:\Windows\Fonts untuk pengembangan lokal.
const scriptDir = path.dirname(fileURLToPath(import.meta.url));
const bundledFontDir = path.join(path.resolve(scriptDir, '..'), 'resources', 'fonts');
const windowsFontDir = 'C:\\Windows\\Fonts';

const resolveFontPath = (fileName) => {
  const bundled = path.join(bundledFontDir, fileName);
  if (fs.existsSync(bundled)) return bundled;
  return path.join(windowsFontDir, fileName);
};

const arialRegularPath = resolveFontPath('arial.ttf');
const arialBoldPath = resolveFontPath('arialbd.ttf');
const arialItalicPath = resolveFontPath('ariali.ttf');
const arialBoldItalicPath = resolveFontPath('arialbi.ttf');

const doc = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });
const pageWidth = doc.internal.pageSize.getWidth();
const pageHeight = doc.internal.pageSize.getHeight();

// --- INSTRUMENTASI DEBUG (aktif hanya bila SOP_DEBUG_SEG=1) ---
const __dbg = { segs: [], labels: [], pelaksanaLeftX: null, ctx: '' };
// Registri seluruh segmen garis konektor agar penempatan label Y/T juga dapat
// menghindari garis (bukan hanya outline shape).
const segRegistry = [];
const __origDocLine = doc.line.bind(doc);
doc.line = (x1, y1, x2, y2, style) => {
  segRegistry.push({ page: doc.getCurrentPageInfo().pageNumber, x1, y1, x2, y2 });
  if (process.env.SOP_DEBUG_SEG) {
    __dbg.segs.push({ p: doc.getCurrentPageInfo().pageNumber, x1, y1, x2, y2, phase: __dbg.phase || 'other', ctx: __dbg.ctx || '' });
  }
  return __origDocLine(x1, y1, x2, y2, style);
};

// --- Registri shape node ---
// Setiap shape (process/start-end/diamond) dicatat agar penempatan label cabang
// Y/T dapat menghindari garis shape node (tidak menabrak).
const shapeRegistry = [];
// Batas kiri area Pelaksana (tepi kanan kolom Kegiatan). Dipakai agar label cabang
// Y/T tidak pernah jatuh ke kolom Kegiatan selama masih ada ruang di area Pelaksana.
let pelaksanaLeftBound = null;
// Label cabang Y/T digambar paling akhir (setelah semua garis) agar latar putih
// (halo) tidak tertimpa garis konektor sehingga teks tetap bersih.
const branchLabelQueue = [];
const queueBranchLabel = (label, x, y, side = 'exact') => {
  branchLabelQueue.push({ label, x, y, side, page: doc.getCurrentPageInfo().pageNumber });
};
const shapeOutlineEdges = (s) => {
  const pts = s.type === 'decision'
    ? [[s.cx + s.size, s.cy], [s.cx, s.cy - s.vSize], [s.cx - s.size, s.cy], [s.cx, s.cy + s.vSize]]
    : (() => {
      const h = s.size / 2;
      return [[s.cx - s.size, s.cy - h], [s.cx + s.size, s.cy - h], [s.cx + s.size, s.cy + h], [s.cx - s.size, s.cy + h]];
    })();
  return pts.map((p, i) => [p, pts[(i + 1) % pts.length]]);
};
const boxToSegmentDistance = (l, r, t, b, x1, y1, x2, y2) => {
  const ptDist = (px, py) => {
    const dx = Math.max(l - px, 0, px - r);
    const dy = Math.max(t - py, 0, py - b);
    return Math.hypot(dx, dy);
  };
  let d = Math.min(ptDist(x1, y1), ptDist(x2, y2));
  for (let i = 1; i < 16 && d > 0.001; i++) {
    const f = i / 16;
    d = Math.min(d, ptDist(x1 + (x2 - x1) * f, y1 + (y2 - y1) * f));
  }
  return d;
};
const labelShapeClearance = (cx, cy, w, h, page) => {
  const l = cx - (w / 2);
  const r = cx + (w / 2);
  const t = cy - (h / 2);
  const b = cy + (h / 2);
  let best = Infinity;
  for (const s of shapeRegistry) {
    if (s.page !== page) continue;
    if (Math.abs(s.cy - cy) > 24) continue;
    for (const [a, c] of shapeOutlineEdges(s)) {
      best = Math.min(best, boxToSegmentDistance(l, r, t, b, a[0], a[1], c[0], c[1]));
    }
  }
  return best;
};
const labelTouchesShape = (cx, cy, w, h, page) => labelShapeClearance(cx, cy, w, h, page) < 0.9;
const segBoxDistance = (x1, y1, x2, y2, l, r, t, b) => {
  const ptDist = (px, py) => {
    const dx = Math.max(l - px, 0, px - r);
    const dy = Math.max(t - py, 0, py - b);
    return Math.hypot(dx, dy);
  };
  let d = Math.min(ptDist(x1, y1), ptDist(x2, y2));
  for (let i = 1; i < 16 && d > 0.001; i++) {
    const f = i / 16;
    d = Math.min(d, ptDist(x1 + (x2 - x1) * f, y1 + (y2 - y1) * f));
  }
  return d;
};
const labelLineClearance = (cx, cy, w, h, page) => {
  const l = cx - (w / 2);
  const r = cx + (w / 2);
  const t = cy - (h / 2);
  const b = cy + (h / 2);
  let best = Infinity;
  for (const s of segRegistry) {
    if (s.page !== page) continue;
    if (Math.min(s.y1, s.y2) > b + 5 || Math.max(s.y1, s.y2) < t - 5) continue;
    best = Math.min(best, segBoxDistance(s.x1, s.y1, s.x2, s.y2, l, r, t, b));
  }
  return best;
};

const PURE_BLACK = [0, 0, 0];
const PURE_WHITE = [255, 255, 255];
const SHAPE_FILL = [222, 235, 247];
const HEADER_FILL_BLUE = [31, 78, 121];
const SHAPE_TEXT_WHITE = [0, 0, 0];
const LINE_WIDTH_MM = 0.32;
const SHAPE_STROKE_MM = 0.34;
const ARROW_PENETRATE_MM = 0.04;
const NODE_SIZE = 6.2;
const DIAMOND_SCALE = 1.3;

const hasArialRegular = fs.existsSync(arialRegularPath);
const hasArialBold = fs.existsSync(arialBoldPath);
const hasArialItalic = fs.existsSync(arialItalicPath);
const hasArialBoldItalic = fs.existsSync(arialBoldItalicPath);

if (hasArialRegular) {
  doc.addFileToVFS('arial.ttf', fs.readFileSync(arialRegularPath).toString('base64'));
  doc.addFont('arial.ttf', 'Arial', 'normal');
}

if (hasArialBold) {
  doc.addFileToVFS('arialbd.ttf', fs.readFileSync(arialBoldPath).toString('base64'));
  doc.addFont('arialbd.ttf', 'Arial', 'bold');
}

if (hasArialItalic) {
  doc.addFileToVFS('ariali.ttf', fs.readFileSync(arialItalicPath).toString('base64'));
  doc.addFont('ariali.ttf', 'Arial', 'italic');
}

if (hasArialBoldItalic) {
  doc.addFileToVFS('arialbi.ttf', fs.readFileSync(arialBoldItalicPath).toString('base64'));
  doc.addFont('arialbi.ttf', 'Arial', 'bolditalic');
}

const regularFont = hasArialRegular ? 'Arial' : 'helvetica';
const boldFont = hasArialBold ? 'Arial' : 'helvetica';

const setRegular = () => doc.setFont(regularFont, 'normal');
const setBold = () => doc.setFont(boldFont, 'bold');
// Saat file Arial tidak tersedia (mis. server hosting Linux tanpa C:\Windows\Fonts),
// gunakan font standar jsPDF yang tetap mendukung gaya italic & bolditalic agar
// stilan tetap muncul, bukan jatuh ke gaya normal.
const setItalic = () => (hasArialItalic ? doc.setFont('Arial', 'italic') : doc.setFont('helvetica', 'italic'));
const setBoldItalic = () => {
  if (hasArialBoldItalic) return doc.setFont('Arial', 'bolditalic');
  if (hasArialRegular || hasArialBold) return doc.setFont('Arial', 'bold');
  return doc.setFont('helvetica', 'bolditalic');
};

// Pastikan seluruh teks dokumen memakai Arial sebagai default, bukan helvetica bawaan jsPDF.
setRegular();

const formatDate = (value) => {
  if (!value) return '-';
  try {
    return new Intl.DateTimeFormat('id-ID', {
      day: 'numeric',
      month: 'long',
      year: 'numeric',
    }).format(new Date(value));
  } catch {
    return String(value);
  }
};

const numberedList = (items = []) => {
  if (!Array.isArray(items) || items.length === 0) return '-';
  // Bila hanya satu butir, tidak perlu penomoran ("1. ") agar tampilan lebih bersih.
  if (items.length === 1) return `${items[0]}`;
  return items.map((item, index) => `${index + 1}. ${item}`).join('\n');
};

const bulletList = (items = []) => {
  if (!Array.isArray(items) || items.length === 0) return '-';
  return items.map((item) => `- ${item}`).join('\n');
};

// Bungkus daftar bernomor/bullet dengan "hanging indent": baris lanjutan menjorok
// sejajar dengan teks setelah nomor/bullet (bukan menempel ke tepi kiri). Dipakai
// sebagai fungsi `overflow` kolom daftar (Mutu Baku serta bagian Identitas SOP).
// Indentasi memakai non-breaking space (\u00A0) karena spasi biasa dipangkas oleh
// proses wrapping autoTable.
const hangingListOverflow = (text, textSpace) => {
  // autoTable sudah memecah teks per baris, sehingga `text` biasanya berupa array.
  const rawLines = Array.isArray(text) ? text.slice() : String(text ?? '').split('\n');
  const nbsp = '\u00A0';
  const nbspWidth = doc.getTextWidth(nbsp) || doc.getTextWidth(' ') || 1;
  const result = [];

  rawLines.forEach((line) => {
    const match = line.match(/^(\d+\.\s+|-\s+)/);
    const prefix = match ? match[1] : '';

    if (!prefix) {
      result.push(...doc.splitTextToSize(line, Math.max(4, textSpace)));
      return;
    }

    const body = line.slice(prefix.length);
    const prefixWidth = doc.getTextWidth(prefix);
    const indentCount = Math.max(0, Math.round(prefixWidth / nbspWidth));
    const indent = nbsp.repeat(indentCount);
    const wrapped = doc.splitTextToSize(body, Math.max(4, textSpace - prefixWidth));

    if (wrapped.length === 0) {
      result.push(prefix.trimEnd());
      return;
    }

    result.push(prefix + wrapped[0]);
    for (let i = 1; i < wrapped.length; i += 1) {
      result.push(indent + wrapped[i]);
    }
  });

  return result.length ? result : [''];
};

const drawCenteredTextBlock = (lines, centerX, startY, lineHeight) => {
  lines.forEach((line, index) => {
    doc.text(line, centerX, startY + (index * lineHeight), { align: 'center' });
  });
};

const loadLogoDataUrl = () => {
  if (!payload.logo_path || !fs.existsSync(payload.logo_path)) return null;
  const ext = path.extname(payload.logo_path).slice(1).toUpperCase() || 'PNG';
  const mime = ext === 'JPG' ? 'JPEG' : ext;
  return {
    type: mime,
    data: `data:image/${mime.toLowerCase()};base64,${fs.readFileSync(payload.logo_path).toString('base64')}`,
  };
};

// --- Geometri diamond keputusan ---
// Tinggi/lebar diamond disesuaikan dengan panjang teks decision agar seluruh
// tulisan tetap terbaca. Lebar melebar mengikuti kebutuhan teks, sedangkan tinggi
// dibatasi agar shape tidak menimpa baris tabel di atas/bawahnya.
const BASE_DIAMOND_SIZE = NODE_SIZE * DIAMOND_SCALE;
const BASE_DIAMOND_VSIZE = BASE_DIAMOND_SIZE * 0.8;
const MAX_DIAMOND_SIZE = NODE_SIZE * 1.85;
const MAX_DIAMOND_VSIZE = NODE_SIZE * 1.10;
// Ukuran font dicoba dari besar ke kecil. Bila teks decision terlalu panjang, font
// dikecilkan agar tulisan tetap muat tanpa melebarkan diamond keluar dari kolom tabel.
const DIAMOND_TEXT_FONT_SIZES = [6.3, 5.9, 5.5, 5.1, 4.7, 4.4, 4.1, 3.8, 3.5];
const diamondGeometryCache = new Map();

// Setengah lebar maksimum diamond. Dikunci sebesar lebar kolom Pelaksana agar shape
// tidak keluar dari sel; sisa penyesuaian dilakukan dengan mengecilkan font.
let diamondMaxHalfWidth = MAX_DIAMOND_SIZE;
const setDiamondMaxWidth = (columnWidth) => {
  const usableHalf = (columnWidth / 2) - 0.5;
  diamondMaxHalfWidth = Math.min(MAX_DIAMOND_SIZE, Math.max(BASE_DIAMOND_SIZE, usableHalf));
};

const diamondGeometry = (label) => {
  const text = String(label || '').trim();
  if (!text) {
    return { size: Math.min(BASE_DIAMOND_SIZE, diamondMaxHalfWidth), vSize: BASE_DIAMOND_VSIZE, lines: [], fontSize: DIAMOND_TEXT_FONT_SIZES[0] };
  }
  if (diamondGeometryCache.has(text)) {
    return diamondGeometryCache.get(text);
  }

  const pad = 1.0;
  let best = null;

  for (const fontSize of DIAMOND_TEXT_FONT_SIZES) {
    doc.setFont(boldFont, 'bold');
    doc.setFontSize(fontSize);
    const lineHeight = fontSize * 0.381;

    let size = Math.min(BASE_DIAMOND_SIZE, diamondMaxHalfWidth);
    let lines = doc.splitTextToSize(text, size * 1.5);
    let needed = size;

    // Perbesar diamond sedikit demi sedikit sampai seluruh baris teks (termasuk baris
    // paling atas/bawah pada area diamond yang menyempit) muat di dalamnya.
    for (let i = 0; i < 8; i++) {
      const count = Math.max(lines.length, 1);
      const halfExtent = (((count - 1) / 2) * lineHeight) + (lineHeight / 2);
      const vSize = Math.max(BASE_DIAMOND_VSIZE, halfExtent + 1.0);
      needed = size;
      lines.forEach((line, index) => {
        const dy = (Math.abs(((count - 1) / 2) - index) * lineHeight) + (lineHeight / 2);
        const shrink = Math.max(0.18, 1 - (dy / vSize));
        needed = Math.max(needed, ((doc.getTextWidth(line) / 2) + pad) / shrink);
      });
      const capped = Math.min(needed, diamondMaxHalfWidth);
      if (Math.abs(capped - size) < 0.05) {
        size = capped;
        break;
      }
      size = capped;
      lines = doc.splitTextToSize(text, size * 1.5);
    }

    const count = Math.max(lines.length, 1);
    const halfExtent = (((count - 1) / 2) * lineHeight) + (lineHeight / 2);
    const vSize = Math.max(BASE_DIAMOND_VSIZE, halfExtent + 1.0);
    // Tinggi dibatasi MAX_DIAMOND_VSIZE agar shape tidak menimpa baris tabel di atas/bawah.
    const geometry = { size, vSize: Math.min(vSize, MAX_DIAMOND_VSIZE), lines, fontSize };

    if (needed <= diamondMaxHalfWidth + 0.01 && vSize <= MAX_DIAMOND_VSIZE + 0.01) {
      diamondGeometryCache.set(text, geometry);
      return geometry;
    }
    if (!best || (geometry.size + geometry.vSize) < (best.size + best.vSize)) {
      best = geometry;
    }
  }

  diamondGeometryCache.set(text, best);
  return best;
};

const shapeEdgeOffsets = (type, label = '') => {
  switch (type) {
    case 'decision': {
      const geometry = diamondGeometry(label);
      return {
        top: geometry.vSize,
        bottom: geometry.vSize,
        left: geometry.size,
        right: geometry.size,
      };
    }
    case 'start':
    case 'end':
      return { top: NODE_SIZE / 2, bottom: NODE_SIZE / 2, left: NODE_SIZE, right: NODE_SIZE };
    default:
      return { top: NODE_SIZE / 2, bottom: NODE_SIZE / 2, left: NODE_SIZE, right: NODE_SIZE };
  }
};

const drawPageOne = () => {
  const startX = 10;
  const startY = 10;
  const outerW = pageWidth - 20;
  const midX = startX + (outerW / 2);
  const rightX = pageWidth - 10;
  const rowH = 7;

  doc.setDrawColor(...PURE_BLACK);
  doc.setLineWidth(SHAPE_STROKE_MM);

  const drawRightRow = (y, label, value, options = {}) => {
    const tall = options.tall === true;
    const isLast = options.isLast === true;
    const h = tall ? 42 : rowH;
    const labelSplitX = midX + 40;

    doc.line(labelSplitX, y, labelSplitX, y + h);

    setBold();
    doc.setFontSize(10);
    doc.text(label, midX + 2, y + (tall ? 5 : (h / 2) + 1));

    setRegular();
    doc.setFontSize(10);

    if (tall) {
      const valueCenterX = labelSplitX + ((rightX - labelSplitX) / 2);
      const positionLines = String(payload.approval_position || 'Kepala Badan Pusat Statistik Kabupaten Gorontalo Utara')
        .split(/\r?\n/)
        .flatMap((line) => doc.splitTextToSize(line, rightX - labelSplitX - 8));

      drawCenteredTextBlock(positionLines, valueCenterX, y + 5, 5);

      setBold();
      const approvalName = String(payload.approval_name || '-');
      doc.text(approvalName, valueCenterX, y + 33, { align: 'center' });
      const textWidth = doc.getTextWidth(approvalName);
      doc.setLineWidth(SHAPE_STROKE_MM * 1.4);
      doc.line(valueCenterX - (textWidth / 2), y + 34, valueCenterX + (textWidth / 2), y + 34);
      doc.setLineWidth(SHAPE_STROKE_MM);

      setRegular();
      doc.text(`NIP. ${payload.approval_nip || '-'}`, valueCenterX, y + 38, { align: 'center' });
    } else {
      doc.text(value, labelSplitX + 2, y + (h / 2) + 1);
    }

    if (!isLast) {
      doc.line(midX, y + h, rightX, y + h);
    }

    return y + h;
  };

  let currentY = startY;
  currentY = drawRightRow(currentY, 'NOMOR SOP', `: ${payload.sop_number || '-'}`);
  currentY = drawRightRow(currentY, 'TGL. PEMBUATAN', `: ${formatDate(payload.creation_date)}`);
  currentY = drawRightRow(currentY, 'TGL. REVISI', `: ${formatDate(payload.revision_date)}`);
  currentY = drawRightRow(currentY, 'TGL. EFEKTIF', `: ${formatDate(payload.effective_date)}`);
  currentY = drawRightRow(currentY, 'DISAHKAN OLEH', '', { tall: true, isLast: true });

  doc.line(midX, currentY, rightX, currentY);

  setRegular();
  doc.setFontSize(9.5);
  const namaSopWidth = rightX - (midX + 44);
  const namaSopLines = doc.splitTextToSize(`: ${payload.title || '-'}`, namaSopWidth);
  const namaSopHeight = Math.max(rowH, (namaSopLines.length * 5) + 2);
  doc.line(midX + 40, currentY, midX + 40, currentY + namaSopHeight);
  setBold();
  doc.text('NAMA SOP', midX + 2, currentY + (namaSopHeight / 2) + 1);
  setRegular();
  if (namaSopLines.length === 1) {
    doc.text(namaSopLines[0], midX + 42, currentY + (namaSopHeight / 2) + 1);
  } else {
    doc.text(namaSopLines, midX + 42, currentY + 5);
  }
  currentY += namaSopHeight;

  const finalHeaderHeight = currentY - startY;
  doc.rect(startX, startY, outerW, finalHeaderHeight);
  doc.line(midX, startY, midX, startY + finalHeaderHeight);

  const leftCenterX = (startX + midX) / 2;
  const leftCenterY = startY + (finalHeaderHeight / 2);
  const logo = loadLogoDataUrl();
  const agencyLines = Array.isArray(payload.agency_lines) ? payload.agency_lines : [];
  const maxLogoWidth = 30;
  const maxLogoHeight = 24;
  let logoWidth = maxLogoWidth;
  let logoHeight = maxLogoHeight;

  if (logo) {
    const logoProps = doc.getImageProperties(logo.data);
    const ratio = logoProps.width / logoProps.height;
    logoWidth = maxLogoWidth;
    logoHeight = logoWidth / ratio;

    if (logoHeight > maxLogoHeight) {
      logoHeight = maxLogoHeight;
      logoWidth = logoHeight * ratio;
    }
  }

  const logoTextGap = 10;
  const agencyLineHeight = 7;
  const agencyBlockHeight = agencyLines.length * agencyLineHeight;
  const totalLeftBlockHeight = (logo ? logoHeight : 0) + (logo ? logoTextGap : 0) + agencyBlockHeight;
  const groupStartY = leftCenterY - (totalLeftBlockHeight / 2);

  if (logo) {
    doc.addImage(logo.data, logo.type, leftCenterX - (logoWidth / 2), groupStartY, logoWidth, logoHeight);
  }

  doc.setFontSize(14);
  const agencyStartY = groupStartY + (logo ? logoHeight + logoTextGap : 0) + 3;
  // Baris pertama (BADAN PUSAT STATISTIK) dicetak miring sekaligus tebal, baris berikutnya tebal.
  agencyLines.forEach((line, index) => {
    if (index === 0) {
      setBoldItalic();
    } else {
      setBold();
    }
    doc.text(line, leftCenterX, agencyStartY + (index * agencyLineHeight), { align: 'center' });
  });

  autoTable(doc, {
    startY: startY + finalHeaderHeight,
    margin: { left: 10, right: 10 },
    body: [
      [
        { content: 'DASAR HUKUM:', styles: { fontStyle: 'bold', valign: 'middle' } },
        { content: 'KUALIFIKASI PELAKSANA:', styles: { fontStyle: 'bold', valign: 'middle' } },
      ],
      [
        { content: numberedList(payload.legal_basis), styles: { valign: 'top', overflow: hangingListOverflow } },
        { content: bulletList(payload.executor_qualifications), styles: { valign: 'top', overflow: hangingListOverflow } },
      ],
      [
        { content: 'KETERKAITAN:', styles: { fontStyle: 'bold', valign: 'middle' } },
        { content: 'PERALATAN/PERLENGKAPAN:', styles: { fontStyle: 'bold', valign: 'middle' } },
      ],
      [
        { content: numberedList(payload.related_documents), styles: { valign: 'top', overflow: hangingListOverflow } },
        { content: numberedList(payload.equipment), styles: { valign: 'top', overflow: hangingListOverflow } },
      ],
      [
        { content: 'PERINGATAN:', styles: { fontStyle: 'bold', valign: 'middle' } },
        { content: 'PENCATATAN DAN PENDATAAN:', styles: { fontStyle: 'bold', valign: 'middle' } },
      ],
      [
        { content: numberedList(payload.warnings), styles: { valign: 'top', overflow: hangingListOverflow } },
        { content: numberedList(payload.recording), styles: { valign: 'top', overflow: hangingListOverflow } },
      ],
    ],
    theme: 'plain',
    styles: {
      font: regularFont,
      fontStyle: 'normal',
      fontSize: 10,
      cellPadding: 3,
      lineColor: PURE_BLACK,
      lineWidth: SHAPE_STROKE_MM,
      valign: 'top',
      overflow: 'linebreak',
      textColor: PURE_BLACK,
    },
    columnStyles: {
      0: { cellWidth: (pageWidth - 20) / 2 },
      1: { cellWidth: (pageWidth - 20) / 2 },
    },
    tableWidth: pageWidth - 20,
  });
  return doc.lastAutoTable?.finalY ?? (startY + 5);
};

const drawDiamond = (x, y, label = '') => {
  // Geometri diambil dari diamondGeometry(label) agar polygon, teks, dan titik
  // konektor memakai ukuran yang sama (teks panjang membuat diamond membesar).
  const geometry = diamondGeometry(label);
  const size = geometry.size;
  const vSize = geometry.vSize;
  shapeRegistry.push({ page: doc.getCurrentPageInfo().pageNumber, type: 'decision', cx: x, cy: y, size, vSize });
  doc.setDrawColor(...PURE_BLACK);
  doc.setFillColor(...SHAPE_FILL);
  doc.setLineWidth(SHAPE_STROKE_MM);
  doc.lines(
    [[size, -vSize], [size, vSize], [-size, vSize], [-size, -vSize]],
    x - size,
    y,
    [1, 1],
    'FD',
    true
  );

  if (label) {
    doc.setTextColor(...PURE_BLACK);
    doc.setFont(boldFont, 'bold');
    doc.setFontSize(geometry.fontSize);
    const lineHeight = geometry.fontSize * 0.381;
    const textLines = (geometry.lines && geometry.lines.length)
      ? geometry.lines
      : doc.splitTextToSize(label, size * 1.5);
    const totalHeight = textLines.length * lineHeight;
    const startY = y - (totalHeight / 2) + (lineHeight / 2);
    textLines.forEach((line, index) => {
      doc.text(line, x, startY + (index * lineHeight), { align: 'center', baseline: 'middle' });
    });
    doc.setTextColor(...PURE_BLACK);
  }
};

const drawStartEndShape = (x, y, size, label) => {
  shapeRegistry.push({ page: doc.getCurrentPageInfo().pageNumber, type: 'startend', cx: x, cy: y, size });
  doc.setDrawColor(...PURE_BLACK);
  doc.setFillColor(...SHAPE_FILL);
  doc.setLineWidth(SHAPE_STROKE_MM);
  doc.roundedRect(x - size, y - (size / 2), size * 2, size, 3, 3, 'FD');
  doc.setTextColor(...SHAPE_TEXT_WHITE);
  doc.setFont(boldFont, 'bold');
  doc.setFontSize(6.8);
  doc.text(label, x, y, { align: 'center', baseline: 'middle' });
  doc.setTextColor(...PURE_BLACK);
};

const drawProcessShape = (x, y, size) => {
  shapeRegistry.push({ page: doc.getCurrentPageInfo().pageNumber, type: 'process', cx: x, cy: y, size });
  doc.setDrawColor(...PURE_BLACK);
  doc.setFillColor(...SHAPE_FILL);
  doc.setLineWidth(SHAPE_STROKE_MM);
  doc.rect(x - size, y - (size / 2), size * 2, size, 'FD');
};

const drawArrow = (x, y, direction) => {
  const s = 1.0;
  const t = 0.7;
  doc.setDrawColor(...PURE_BLACK);
  doc.setFillColor(...PURE_BLACK);
  doc.setLineWidth(LINE_WIDTH_MM);
  if (direction === 'down') {
    const tip = [x, y + ARROW_PENETRATE_MM];
    const tail = [x, tip[1] - s];
    doc.triangle(tip[0], tip[1], tail[0] - t, tail[1], tail[0] + t, tail[1], 'DF');
  }
  if (direction === 'up') {
    const tip = [x, y - ARROW_PENETRATE_MM];
    const tail = [x, tip[1] + s];
    doc.triangle(tip[0], tip[1], tail[0] - t, tail[1], tail[0] + t, tail[1], 'DF');
  }
  if (direction === 'right') {
    const tip = [x + ARROW_PENETRATE_MM, y];
    const tail = [tip[0] - s, y];
    doc.triangle(tip[0], tip[1], tail[0], tail[1] - t, tail[0], tail[1] + t, 'DF');
  }
  if (direction === 'left') {
    const tip = [x - ARROW_PENETRATE_MM, y];
    const tail = [tip[0] + s, y];
    doc.triangle(tip[0], tip[1], tail[0], tail[1] - t, tail[0], tail[1] + t, 'DF');
  }
};

const drawBranchLabel = (label, x, y, side) => {
  doc.setFontSize(9.5);
  doc.setFont(boldFont, 'bold');
  let offsetX = 2.5;
  let offsetY = 2.0;
  if (side === 'exact') { offsetX = 0; offsetY = 0; }
  else if (side === 'right') { offsetX = 2.2; offsetY = 2.2; }
  else if (side === 'left') { offsetX = -4.2; offsetY = 2.2; }
  else if (side === 'bottom') { offsetX = 2.0; offsetY = 3.4; }
  else if (side === 'top') { offsetX = 2.0; offsetY = -1.4; }

  const textWidth = doc.getTextWidth(label);
  const padX = 0.9;
  const boxHeight = 3.8;
  const boxWidth = textWidth + (padX * 2);

  // --- Hindari label menabrak garis shape node (mis. outline diamond / kotak
  // process) dan hindari jatuh ke kolom Kegiatan. Bila posisi awal tidak layak,
  // cari kandidat terdekat yang punya jarak aman terbesar ke seluruh shape. ---
  const halfW = boxWidth / 2;
  const insideBand = (cx) => pelaksanaLeftBound === null || (cx - halfW) >= (pelaksanaLeftBound + 0.2);
  const SHAPE_MIN = 0.9;
  const LINE_MIN = 0.7;
  // Kelayakan posisi: cukup jauh dari outline shape DAN dari garis konektor.
  const clearanceOf = (cx, cy, page) => {
    const sc = labelShapeClearance(cx, cy, boxWidth, boxHeight, page);
    const lc = labelLineClearance(cx, cy, boxWidth, boxHeight, page);
    return { sc, lc, feasible: sc >= SHAPE_MIN && lc >= LINE_MIN };
  };
  let textX = x + offsetX;
  let textY = y + offsetY;
  const labelPage = doc.getCurrentPageInfo().pageNumber;
  if (!insideBand(textX) || !clearanceOf(textX, textY, labelPage).feasible) {
    // Kandidat DIBATASI radius kecil (~5mm) dan dipilih yang TERDEKAT yang layak,
    // supaya label Y/T tetap menempel dekat shape keputusan dan tidak "melayang"
    // jauh pada SOP berkolom sempit (label yang terlalu jauh membuat sulit
    // membedakan garis milik Y dan garis milik T).
    const candidates = [
      [0, -2.6], [0, 2.6], [2.6, 0], [-2.6, 0],
      [2.2, -2.0], [-2.2, -2.0], [2.2, 2.0], [-2.2, 2.0],
      [0, -3.8], [0, 3.8], [3.8, 0], [-3.8, 0],
      [3.0, -2.4], [-3.0, -2.4], [3.0, 2.4], [-3.0, 2.4],
      [0, -5.0], [0, 5.0], [5.0, 0], [-5.0, 0],
      [4.2, -2.8], [-4.2, -2.8], [4.2, 2.8], [-4.2, 2.8],
      [3.0, -4.0], [-3.0, -4.0], [3.0, 4.0], [-3.0, 4.0],
    ];
    let bestX = null;
    let bestY = null;
    let bestCost = Infinity;
    let altX = null;
    let altY = null;
    let altScore = -Infinity;
    let altCost = Infinity;
    for (const [dx, dy] of candidates) {
      const cx2 = textX + dx;
      const cy2 = textY + dy;
      if (!insideBand(cx2)) continue;
      const cost = Math.hypot(dx, dy);
      const { sc, lc, feasible } = clearanceOf(cx2, cy2, labelPage);
      if (feasible) {
        if (cost < bestCost) { bestX = cx2; bestY = cy2; bestCost = cost; }
      } else {
        // Cadangan: posisi paling sedikit berbenturan, tetap dekat ke shape.
        const score = Math.min(sc, lc);
        if (score > altScore + 0.15 || (Math.abs(score - altScore) <= 0.15 && cost < altCost)) {
          altX = cx2; altY = cy2; altScore = score; altCost = cost;
        }
      }
    }
    if (bestX !== null) {
      textX = bestX;
      textY = bestY;
    } else if (altX !== null) {
      textX = altX;
      textY = altY;
    } else if (pelaksanaLeftBound !== null && !insideBand(textX)) {
      // Tidak ada posisi ideal: minimal jangan sampai masuk kolom Kegiatan.
      textX = pelaksanaLeftBound + 0.2 + halfW;
    }
  }

  if (process.env.SOP_DEBUG_SEG) {
    __dbg.labels.push({
      label, page: labelPage,
      cx: textX, cy: textY, hw: (textWidth / 2) + padX, hh: boxHeight / 2,
    });
  }
  doc.setFillColor(...PURE_WHITE);
  doc.rect(
    textX - (textWidth / 2) - padX,
    textY - (boxHeight / 2),
    textWidth + (padX * 2),
    boxHeight,
    'F'
  );

  doc.setTextColor(...PURE_BLACK);
  doc.text(label, textX, textY, { align: 'center', baseline: 'middle' });
  doc.setFont(regularFont, 'normal');
};

const setLineStyle = () => {
  doc.setDrawColor(...PURE_BLACK);
  doc.setLineWidth(LINE_WIDTH_MM);
};

const drawActivityTableAndFlows = (overrideStartY = null) => {
  const minSpaceForActivityStart = 80;
  const bottomMargin = 10;

  // Jeda pemisah antara blok Identitas SOP (cover) dan tabel Uraian Kegiatan supaya
  // kedua tabel terlihat jelas sebagai dua bagian dokumen yang berbeda.
  const coverGap = 15;

  let actualStartY = 10;
  if (overrideStartY !== null && (pageHeight - overrideStartY - coverGap - bottomMargin) >= minSpaceForActivityStart) {
    // Lanjutkan di halaman yang sama, di bawah akhir tabel cover, dengan jeda lega.
    actualStartY = overrideStartY + coverGap;
  } else {
    doc.addPage();
    actualStartY = 10;
  }


  const activities = Array.isArray(payload.activities) ? payload.activities : [];

  const rawExecutors = Array.isArray(payload.executors) && payload.executors.length > 0
    ? payload.executors
    : [{ key: 'executor', label: 'Pelaksana' }];

  const usedKeys = [];
  for (const row of activities) {
    const nodes = Array.isArray(row.flow_nodes) ? row.flow_nodes : [];
    for (const n of nodes) {
      const k = String(n.executor_key || '').trim();
      if (k && !usedKeys.includes(k)) usedKeys.push(k);
    }
  }
  let executors = rawExecutors;
  if (usedKeys.length > 0) {
    const byKey = {};
    for (const e of rawExecutors) byKey[String(e.key)] = e;
    executors = usedKeys.map((key) => byKey[key] || { key: String(key), label: String(key) });
  }

  const cellCoordinates = {};
  const roleMap = executors.map((executor) => executor.key);
  const getRoleIndex = (role) => roleMap.indexOf(role);
  const hasNumericTarget = (value) => Number.isInteger(Number(value)) && Number(value) > 0;
  const firstTargetMeta = (activityIndex, executorKey = '') => {
    if (activityIndex < 0 || !activities[activityIndex]) return null;
    const targetNodes = Array.isArray(activities[activityIndex].flow_nodes) ? activities[activityIndex].flow_nodes : [];
    const normalizedExecutorKey = String(executorKey || '').trim();
    const targetFirst = normalizedExecutorKey
      ? (targetNodes.find((node) => node.executor_key === normalizedExecutorKey) || targetNodes[0])
      : targetNodes[0];
    if (!targetFirst) return null;
    const targetExecutor = executors.find((executor) => executor.key === targetFirst.executor_key);
    return {
      node: targetFirst,
      executorLabel: targetExecutor?.label || targetFirst.executor_key,
      key: `${activityIndex}-${targetFirst.executor_key}`,
    };
  };

  const waktuSpans = {};
  let currentWaktu = '';
  let spanStartIdx = -1;
  let currentSpanCount = 0;
  // Nilai N = jumlah baris maksimal yang boleh digabung pada satu sel Waktu (rowSpan).
  // N = 1 berarti tidak ada penggabungan: tiap baris menampilkan waktunya sendiri.
  // Penggabungan sengaja dinonaktifkan karena sel rowSpan bersifat atomik saat page
  // break dan berisiko menyisakan ruang kosong antar halaman pada berbagai bentuk SOP.
  const MAX_WAKTU_SPAN = 1;

  activities.forEach((activity, index) => {
    const waktu = String(activity.duration || '').trim();
    if (waktu === '') {
      waktuSpans[index] = 1;
      currentWaktu = '';
      spanStartIdx = -1;
      currentSpanCount = 0;
      return;
    }

    const isSameGroup = waktu === currentWaktu && spanStartIdx !== -1;
    const isSpanRoom = isSameGroup && currentSpanCount < MAX_WAKTU_SPAN;

    if (isSpanRoom) {
      waktuSpans[spanStartIdx] += 1;
      waktuSpans[index] = 0;
      currentSpanCount += 1;
      return;
    }

    currentWaktu = waktu;
    spanStartIdx = index;
    waktuSpans[index] = 1;
    currentSpanCount = 1;
  });

  const bodyData = activities.map((activity, index) => {
    const row = [
      index + 1,
      activity.name || '-',
      ...executors.map(() => ''),
      numberedList(activity.quality_requirements || []),
    ];

    if ((waktuSpans[index] ?? 1) > 0) {
      row.push({
        content: activity.duration || '-',
        rowSpan: waktuSpans[index],
        styles: {
          halign: 'center',
          valign: 'middle',
          fontSize: 9,
          fontStyle: 'bold',
          lineColor: [0, 0, 0],
          lineWidth: 0.1,
        },
      });
    }

    row.push(numberedList(activity.outputs || []));
    row.push(activity.notes || '');
    return row;
  });

  const bodyCellMap = {
    no: 0,
    kegiatan: 1,
    pelaksanaStart: 2,
    kelengkapan: 2 + executors.length,
    waktu: 3 + executors.length,
    output: 4 + executors.length,
    keterangan: 5 + executors.length,
  };

  const headTop = [
    { content: 'No', rowSpan: 2 },
    { content: 'Kegiatan', rowSpan: 2 },
    { content: 'Pelaksana', colSpan: executors.length, styles: { halign: 'center' } },
    { content: 'Mutu Baku', colSpan: 3, styles: { halign: 'center' } },
    { content: 'Keterangan', rowSpan: 2 },
  ];

  const headSecond = [
    ...executors.map((executor) => executor.label),
    'Kelengkapan',
    'Waktu',
    'Output',
  ];

  const availableWidth = pageWidth - 20;
  const noWidth = 10;
  // Distribusi lebar kolom disetel agar tidak ada kata yang terpotong paksa
  // (mis. "Perencanaan" / "Koordinator") sehingga dokumen A4 landscape tetap lega.
  const qualityWidth = 30;
  const durationWidth = 16;
  const outputWidth = 27;
  const notesWidth = 28;
  const remainingWidth = availableWidth - noWidth - qualityWidth - durationWidth - outputWidth - notesWidth;
  const minKegiatanWidth = executors.length >= 5 ? 38 : 48;
  // Porsi lebih besar untuk kolom Pelaksana agar label panjang (mis. "Petugas Pengolahan")
  // tidak terpotong di tengah kata pada header tabel.
  const executorSharePct = 0.68;
  let executorWidth = Math.min(28, Math.max(18, (remainingWidth * executorSharePct) / Math.max(executors.length, 1)));
  let kegiatanWidth = remainingWidth - (executorWidth * executors.length);

  if (kegiatanWidth < minKegiatanWidth) {
    executorWidth = Math.max(16, (remainingWidth - minKegiatanWidth) / Math.max(executors.length, 1));
    kegiatanWidth = remainingWidth - (executorWidth * executors.length);
  }

  // Kunci lebar maksimum diamond keputusan sebesar lebar kolom Pelaksana agar shape
  // tidak melebar keluar sel (teks menyesuaikan dengan font yang mengecil).
  setDiamondMaxWidth(executorWidth);

  const columnStyles = {
    0: { cellWidth: noWidth, halign: 'center' },
    1: { cellWidth: kegiatanWidth },
  };

  executors.forEach((_, index) => {
    columnStyles[2 + index] = { cellWidth: executorWidth };
  });

  columnStyles[bodyCellMap.kelengkapan] = { cellWidth: qualityWidth, overflow: hangingListOverflow };
  columnStyles[bodyCellMap.waktu] = { cellWidth: durationWidth, halign: 'center' };
  columnStyles[bodyCellMap.output] = { cellWidth: outputWidth, overflow: hangingListOverflow };
  columnStyles[bodyCellMap.keterangan] = { cellWidth: notesWidth };

  __dbg.phase = 'table';
  autoTable(doc, {
    startY: actualStartY,
    head: [headTop, headSecond],
    body: bodyData,
    theme: 'plain',
    styles: {
      font: regularFont,
      fontStyle: 'normal',
      fontSize: 9,
      cellPadding: 1.5,
      lineColor: PURE_BLACK,
      lineWidth: SHAPE_STROKE_MM,
      valign: 'middle',
      // Tinggi minimal dijaga agar shape flowchart (terutama diamond keputusan yang
      // lebih tinggi daripada node lain) tidak menimpa baris di atas/bawahnya.
      minCellHeight: 14,
      textColor: PURE_BLACK,
    },
    headStyles: {
      font: boldFont,
      fontStyle: 'bold',
      fillColor: HEADER_FILL_BLUE,
      textColor: PURE_WHITE,
      halign: 'center',
      fontSize: 9,
    },
    columnStyles,
    margin: { left: 10, right: 10, top: 10, bottom: 10 },
    tableWidth: availableWidth,
    // Jangan pernah memotong satu baris (beserta shape flowchart di dalamnya) di batas
    // halaman; baris yang tidak muat dipindah utuh ke halaman berikutnya.
    rowPageBreak: 'avoid',
    didDrawCell: (data) => {
      if (data.section === 'body' && data.column.index >= bodyCellMap.pelaksanaStart && data.column.index < bodyCellMap.kelengkapan) {
        const activityIndex = data.row.index;
        const executor = executors[data.column.index - bodyCellMap.pelaksanaStart];
        const key = `${activityIndex}-${executor.key}`;

        cellCoordinates[key] = {
          x: data.cell.x,
          y: data.cell.y,
          w: data.cell.width,
          h: data.cell.height,
          page: doc.getNumberOfPages(),
        };

        const activity = activities[activityIndex];
        const nodes = Array.isArray(activity?.flow_nodes) ? activity.flow_nodes : [];
        const node = nodes.find((item) => item.executor_key === executor.key);

        if (!node) return;

        const cx = data.cell.x + (data.cell.width / 2);
        const cy = data.cell.y + (data.cell.height / 2);

        if (node.type === 'start') {
          drawStartEndShape(cx, cy, NODE_SIZE, 'Start');
        } else if (node.type === 'end') {
          drawStartEndShape(cx, cy, NODE_SIZE, 'End');
        } else if (node.type === 'process') {
          drawProcessShape(cx, cy, NODE_SIZE);
        } else if (node.type === 'decision') {
          drawDiamond(cx, cy, node.label || '');
        }
      }
    },
  });

  __dbg.phase = 'flow';

  const totalPages = doc.getNumberOfPages();

  // Batas area Pelaksana (kolom kiri paling kiri) dan tepi badan tabel.
  // Dipakai agar garis konektor lintas halaman tidak menembus kolom Kegiatan.
  const pelaksanaLeftX = cellCoordinates[`0-${executors[0].key}`]?.x ?? 97;
  __dbg.pelaksanaLeftX = pelaksanaLeftX;
  pelaksanaLeftBound = pelaksanaLeftX;
  const bodyTopY = cellCoordinates[`0-${executors[0].key}`]?.y ?? 30;
  const bodyBottomY = pageHeight - bottomMargin;

  const slotTrackers = {};
  const ensureSlotTracker = (rIdx) => {
    if (!slotTrackers[rIdx]) {
      const nodesR = Array.isArray(activities[rIdx]?.flow_nodes) ? activities[rIdx].flow_nodes : [];
      const t = {};
      nodesR.forEach((n) => {
        t[n.executor_key] = {
          top: { count: 0, positions: { mid: false, upper: false, lower: false } },
          right: { count: 0, positions: { mid: false, upper: false, lower: false } },
          bottom: { count: 0, positions: { mid: false, upper: false, lower: false } },
          left: { count: 0, positions: { mid: false, upper: false, lower: false } },
        };
      });
      slotTrackers[rIdx] = t;
    }
    return slotTrackers[rIdx];
  };

  const acquireSlot = (rIdx, execKey, side) => {
    const track = ensureSlotTracker(rIdx);
    const t = (track[execKey] = track[execKey] || {
      top: { count: 0, positions: { mid: false, upper: false, lower: false } },
      right: { count: 0, positions: { mid: false, upper: false, lower: false } },
      bottom: { count: 0, positions: { mid: false, upper: false, lower: false } },
      left: { count: 0, positions: { mid: false, upper: false, lower: false } },
    });
    const s = t[side];
    s.count++;
    if (s.count === 1 || !s.positions.mid) {
      s.positions.mid = true;
      return 'mid';
    }
    if (!s.positions.upper) {
      s.positions.upper = true;
      return 'upper';
    }
    s.positions.lower = true;
    return 'lower';
  };

  const pointOnSide = (side, slot, cx, cy, offsets) => {
    const delta = 2.3;
    if (side === 'right') {
      let y = cy;
      if (slot === 'upper') y = cy - delta;
      else if (slot === 'lower') y = cy + delta;
      return { x: cx + offsets.right, y };
    }
    if (side === 'left') {
      let y = cy;
      if (slot === 'upper') y = cy - delta;
      else if (slot === 'lower') y = cy + delta;
      return { x: cx - offsets.left, y };
    }
    if (side === 'top') {
      let x = cx;
      if (slot === 'upper') x = cx - delta;
      else if (slot === 'lower') x = cx + delta;
      return { x, y: cy - offsets.top };
    }
    let x = cx;
    if (slot === 'upper') x = cx - delta;
    else if (slot === 'lower') x = cx + delta;
    return { x, y: cy + offsets.bottom };
  };

  const arrowDirForEntry = (entrySide) => {
    if (entrySide === 'left') return 'right';
    if (entrySide === 'right') return 'left';
    if (entrySide === 'top') return 'down';
    return 'up';
  };

  const drawConnectorV2 = (
    fromRIdx, fromExecKey, toRIdx, toExecKey,
    exitSide, entrySide,
    branchLabel = null
  ) => {
    const fromKeyC = `${fromRIdx}-${fromExecKey}`;
    const toKeyC = `${toRIdx}-${toExecKey}`;
    const fromC = cellCoordinates[fromKeyC];
    const toC = cellCoordinates[toKeyC];
    if (!fromC || !toC) return;

    const samePage = fromC.page === toC.page;
    if (!samePage) return;

    if (process.env.SOP_DEBUG_SEG) __dbg.ctx = `connV2 ${fromRIdx}-${fromExecKey}->${toRIdx}-${toExecKey} exit=${exitSide}`;
    doc.setPage(fromC.page);
    setLineStyle();

    const fromNodeRef = (activities[fromRIdx]?.flow_nodes || []).find((n) => n.executor_key === fromExecKey);
    const toNodeRef = (activities[toRIdx]?.flow_nodes || []).find((n) => n.executor_key === toExecKey);
    const fromNodeType = fromNodeRef?.type || 'process';
    const toNodeType = toNodeRef?.type || 'process';
    const fromOffsetsC = shapeEdgeOffsets(fromNodeType, fromNodeRef?.label || '');
    const toOffsetsC = shapeEdgeOffsets(toNodeType, toNodeRef?.label || '');

    const fxC = fromC.x + (fromC.w / 2);
    const fyC = fromC.y + (fromC.h / 2);
    const txC = toC.x + (toC.w / 2);
    const tyC = toC.y + (toC.h / 2);

    const exSlot = acquireSlot(fromRIdx, fromExecKey, exitSide);
    const enSlot = acquireSlot(toRIdx, toExecKey, entrySide);
    const exitP = pointOnSide(exitSide, exSlot, fxC, fyC, fromOffsetsC);
    const entryP = pointOnSide(entrySide, enSlot, txC, tyC, toOffsetsC);

    const dirSign = { right: 1, left: -1, top: -1, bottom: 1 };
    const isVExit = exitSide === 'top' || exitSide === 'bottom';
    const isVEntry = entrySide === 'top' || entrySide === 'bottom';
    const isShortStepCase = (!isVExit && isVEntry) || (isVExit && !isVEntry);
    const straightStep = isShortStepCase ? 1.8 : 2.8;
    const approach = isShortStepCase ? 2.0 : 3.2;
    let stepX = exitP.x;
    let stepY = exitP.y;
    if (!isVExit) stepX += dirSign[exitSide] * straightStep;
    else stepY += dirSign[exitSide] * straightStep;
    // SNAKE: Pastikan stepX/stepY TIDAK dekat border cell (1mm zona aman sekitar garis tabel)
    const fromCellRight = fromC.x + fromC.w;
    const fromCellLeft  = fromC.x;
    const fromCellBot   = fromC.y + fromC.h;
    const fromCellTop   = fromC.y;
    if (!isVExit && exitSide === 'right' && stepX >= (fromCellRight - 0.8) && stepX <= (fromCellRight + 1.2)) { stepX = fromCellRight + 1.8; }
    if (!isVExit && exitSide === 'left'  && stepX <= (fromCellLeft  + 0.8) && stepX >= (fromCellLeft  - 1.2)) { stepX = fromCellLeft  - 1.8; }
    if (isVExit  && exitSide === 'bottom'&& stepY >= (fromCellBot   - 0.8) && stepY <= (fromCellBot   + 1.2)) { stepY = fromCellBot   + 1.8; }
    if (isVExit  && exitSide === 'top'   && stepY <= (fromCellTop   + 0.8) && stepY >= (fromCellTop   - 1.2)) { stepY = fromCellTop   - 1.8; }
    // Cegah garis keluar horizontal menembus tepi kiri area Pelaksana (masuk kolom
    // Kegiatan) selama masih ada ruang di dalam sel.
    if (!isVExit && stepX < pelaksanaLeftX + 1.0) stepX = pelaksanaLeftX + 1.0;

    // ---- Branch Label: Menjauhi shape, garis konektor, dan border cell ----
    if (branchLabel) {
      let lx = exitP.x, ly = exitP.y;
      const fromCellRight = fromC.x + fromC.w;
      const fromCellLeft  = fromC.x;
      const fromCellBot   = fromC.y + fromC.h;
      if (!isVExit) {
        // Cabang horizontal (umumnya "Y"): taruh label DI ATAS garis keluar agar
        // tidak bertumpuk dengan label cabang vertikal ("T") yang turun dari bawah shape.
        lx = exitP.x + (dirSign[exitSide] * 3.2);
        const maxSafeX = fromCellRight + 3.4;
        const minSafeX = fromCellLeft - 4.0;
        if (lx > maxSafeX) lx = maxSafeX;
        if (lx < minSafeX) lx = minSafeX;
        ly = exitP.y - 2.5;
      } else if (exitSide === 'bottom') {
        // Cabang vertikal ke bawah (umumnya "T"): taruh label di sisi KANAN garis,
        // sedikit di bawah ujung shape, sehingga terpisah dari label "Y".
        lx = exitP.x + 2.8;
        ly = exitP.y + 2.4;
        const maxSafeY = fromCellBot - 1.2;
        if (ly > maxSafeY) ly = maxSafeY;
      } else {
        lx = exitP.x + 2.8;
        ly = (exitP.y + stepY) / 2;
      }
      queueBranchLabel(branchLabel, lx, ly, 'exact');
    }

    const sameRow = fromRIdx === toRIdx;
    const sameCol = fromExecKey === toExecKey;

    const L = (x1, y1, x2, y2) => {
      if (Math.abs(x1 - x2) < 0.01 && Math.abs(y1 - y2) < 0.01) return;
      // Anti-diagonal safeguard: jika x BEDA DAN y BEDA, split jadi horizontal + vertical (elbow)
      if (Math.abs(x1 - x2) > 0.01 && Math.abs(y1 - y2) > 0.01) {
        doc.line(x1, y1, x2, y1);
        doc.line(x2, y1, x2, y2);
        return;
      }
      doc.line(x1, y1, x2, y2);
    };

    // Pre-shape point: di sumbu axis entry, mundur approach
    //   left/right entry → y SAMA entryP.y (supaya horizontal terakhir)
    //   top/bottom entry → x SAMA entryP.x (supaya vertikal terakhir)
    let preShapeX = entryP.x;
    let preShapeY = entryP.y;
    if (entrySide === 'left') { preShapeX = entryP.x - approach; preShapeY = entryP.y; }
    if (entrySide === 'right') { preShapeX = entryP.x + approach; preShapeY = entryP.y; }
    if (entrySide === 'top') { preShapeY = entryP.y - approach; preShapeX = entryP.x; }
    if (entrySide === 'bottom') { preShapeY = entryP.y + approach; preShapeX = entryP.x; }
    // SNAKE approach: preShapeX/Y juga harus menjauhi border target cell agar ELBOW approach tidak tepat di garis tabel
    const toCellRight = toC.x + toC.w;
    const toCellLeft  = toC.x;
    const toCellBot   = toC.y + toC.h;
    const toCellTop   = toC.y;
    if (!isVEntry && entrySide === 'right' && preShapeX >= (toCellRight - 0.8) && preShapeX <= (toCellRight + 1.2)) { preShapeX = toCellRight + 1.8; }
    if (!isVEntry && entrySide === 'left'  && preShapeX <= (toCellLeft  + 0.8) && preShapeX >= (toCellLeft  - 1.2)) { preShapeX = toCellLeft  - 1.8; }
    if (isVEntry  && entrySide === 'bottom'&& preShapeY >= (toCellBot   - 0.8) && preShapeY <= (toCellBot   + 1.2)) { preShapeY = toCellBot   + 1.8; }
    if (isVEntry  && entrySide === 'top'   && preShapeY <= (toCellTop   + 0.8) && preShapeY >= (toCellTop   - 1.2)) { preShapeY = toCellTop   - 1.8; }
    // Cegah pendekatan masuk dari kiri menembus tepi kiri area Pelaksana.
    if (!isVEntry && entrySide === 'left' && preShapeX < pelaksanaLeftX + 1.0) preShapeX = pelaksanaLeftX + 1.0;

    if (process.env.SOP_DEBUG_FLOW) {
      console.log('[FLOW]', JSON.stringify({
        label: branchLabel, from: `${fromRIdx}-${fromExecKey}`, to: `${toRIdx}-${toExecKey}`,
        exitSide, entrySide,
        exitP, stepX, stepY, preShapeX, preShapeY, entryP,
        fromCell: { x: fromC.x, w: fromC.w, y: fromC.y, h: fromC.h },
        toCell: { x: toC.x, w: toC.w, y: toC.y, h: toC.h },
        pelaksanaLeftX: pelaksanaLeftX,
      }));
    }

    // KONEKTOR MUNDUR (node tujuan berada di BARIS ATAS, halaman sama):
    // keluar dari source → naik vertikal pada x step → belok horizontal masuk SISI
    // entry node tujuan (kiri/kanan). Rute ini membuat konektor "kembali" bersih
    // dan tidak menumpuk dengan panah sekuensial yang masuk dari ATAS node tujuan.
    if (toRIdx < fromRIdx && (entrySide === 'left' || entrySide === 'right')) {
      const stepOnEntrySide = entrySide === 'left'
        ? stepX < (entryP.x - 0.01)
        : stepX > (entryP.x + 0.01);
      if (stepOnEntrySide) {
        L(exitP.x, exitP.y, stepX, stepY);
        if (Math.abs(stepY - entryP.y) > 0.01) L(stepX, stepY, stepX, entryP.y);
        if (Math.abs(stepX - entryP.x) > 0.01) L(stepX, entryP.y, entryP.x, entryP.y);
        drawArrow(entryP.x, entryP.y, arrowDirForEntry(entrySide));
        return;
      }
    }

    if (sameRow && sameCol) {
      L(exitP.x, exitP.y, stepX, stepY);
      if (!isVExit && !isVEntry) {
        // HH same-col
        L(stepX, stepY, stepX, entryP.y);
        L(stepX, entryP.y, preShapeX, entryP.y);
        L(preShapeX, entryP.y, entryP.x, entryP.y);
      } else if (isVExit && isVEntry) {
        // VV same-col
        L(stepX, stepY, entryP.x, stepY);
        L(entryP.x, stepY, entryP.x, preShapeY);
        L(entryP.x, preShapeY, entryP.x, entryP.y);
      } else if (!isVExit && isVEntry) {
        // HV same-col: exit left/right → entry top/bottom (Process→Decision)
        // VERTIKAL DULU ke preShapeY, baru HORIZONTAL ke entryP.x, lalu vertikal terakhir
        L(stepX, stepY, stepX, preShapeY);
        if (Math.abs(stepX - entryP.x) > 0.015) L(stepX, preShapeY, entryP.x, preShapeY);
        L(entryP.x, preShapeY, entryP.x, entryP.y);
      } else {
        // VH same-col: exit top/bottom → entry left/right
        // HORIZONTAL DULU ke preShapeX, baru VERTIKAL ke entryP.y, lalu horizontal terakhir
        L(stepX, stepY, preShapeX, stepY);
        if (Math.abs(stepY - entryP.y) > 0.015) L(preShapeX, stepY, preShapeX, entryP.y);
        L(preShapeX, entryP.y, entryP.x, entryP.y);
      }
      drawArrow(entryP.x, entryP.y, arrowDirForEntry(entrySide));
      return;
    }

    if (!isVExit && !isVEntry) {
      // HH: exit left/right → entry left/right
      const laneY = exitP.y;
      L(exitP.x, exitP.y, stepX, laneY);
      if (Math.abs(stepX - preShapeX) > 0.1) L(stepX, laneY, preShapeX, laneY);
      // Belok VERTICAL dulu ke y=entryP.y (pada approach x point preShapeX, tepat di belakang shape)
      L(preShapeX, laneY, preShapeX, entryP.y);
      // Horizontal PENDEK TERAKHIR menuju edge shape left/right (y SAMA: guaranteed orthogonal)
      L(preShapeX, entryP.y, entryP.x, entryP.y);
      drawArrow(entryP.x, entryP.y, arrowDirForEntry(entrySide));
      return;
    }

    if (isVExit && !isVEntry) {
      // VH: exit top/bottom → entry left/right
      const laneY = stepY;
      L(exitP.x, exitP.y, stepX, stepY);
      L(stepX, stepY, stepX, laneY);
      if (Math.abs(stepX - preShapeX) > 0.1) L(stepX, laneY, preShapeX, laneY);
      L(preShapeX, laneY, preShapeX, entryP.y);
      L(preShapeX, entryP.y, entryP.x, entryP.y);
      drawArrow(entryP.x, entryP.y, arrowDirForEntry(entrySide));
      return;
    }

    if (!isVExit && isVEntry) {
      // HV: exit left/right → entry top/bottom
      L(exitP.x, exitP.y, stepX, stepY);
      const turnX = stepX;
      if (entrySide === 'top' || entrySide === 'bottom') {
        L(stepX, stepY, turnX, preShapeY);
        if (Math.abs(turnX - entryP.x) > 0.15) L(turnX, preShapeY, entryP.x, preShapeY);
        L(entryP.x, preShapeY, entryP.x, entryP.y);
      } else {
        const laneY = entryP.y;
        L(stepX, stepY, turnX, laneY);
        if (Math.abs(turnX - entryP.x) > 0.1) L(turnX, laneY, entryP.x, laneY);
        L(entryP.x, laneY, entryP.x, entryP.y);
      }
      drawArrow(entryP.x, entryP.y, arrowDirForEntry(entrySide));
      return;
    }

    // isVExit && isVEntry
    const laneY = stepY;
    L(exitP.x, exitP.y, stepX, stepY);
    L(stepX, stepY, stepX, laneY);
    if (Math.abs(stepX - entryP.x) > 0.1) L(stepX, laneY, entryP.x, laneY);
    if (entrySide === 'top' || entrySide === 'bottom') {
      const preY = preShapeY;
      if (Math.abs(laneY - preY) > 0.3) L(entryP.x, laneY, entryP.x, preY);
      L(entryP.x, preY, entryP.x, entryP.y);
    } else {
      L(entryP.x, laneY, entryP.x, entryP.y);
    }
    drawArrow(entryP.x, entryP.y, arrowDirForEntry(entrySide));
  };

  const drawSamePageFlow = () => {
    activities.forEach((activity, rowIndex) => {
      ensureSlotTracker(rowIndex);
    });

    // Mark cross-row entry/exit for first/last node per row
    activities.forEach((activity, rowIndex) => {
      const nodes = Array.isArray(activity.flow_nodes) ? activity.flow_nodes : [];
      if (nodes.length === 0) return;
      const firstN = nodes[0];
      const lastN = nodes[nodes.length - 1];

      if (rowIndex > 0) {
        const prevAct = activities[rowIndex - 1];
        const prevNodes = Array.isArray(prevAct?.flow_nodes) ? prevAct.flow_nodes : [];
        if (prevNodes.length > 0) {
          const prevLast = prevNodes[prevNodes.length - 1];
          const hasExplicitYes = prevLast.type === 'decision' && hasNumericTarget(prevLast.yes_target);
          if (!hasExplicitYes) {
            acquireSlot(rowIndex - 1, prevLast.executor_key, 'bottom');
            acquireSlot(rowIndex, firstN.executor_key, 'top');
          }
        }
      }
    });

    const decBetween = (decCols, fc, tc) => {
      const lo = Math.min(fc, tc);
      const hi = Math.max(fc, tc);
      let cnt = 0;
      for (const d of decCols) {
        if (d > lo && d < hi) cnt++;
      }
      return cnt;
    };
    const pickEntrySide = (fromIdx, toIdx, toNext, decBtw, toType) => {
      if (String(toType || '').toLowerCase() === 'decision') return 'top';
      if (!toNext) return 'top';
      if (fromIdx === toIdx) return 'top';
      const dist = Math.abs(fromIdx - toIdx);
      if (dist <= 1 && decBtw === 0) return 'top';
      return (toIdx < fromIdx) ? 'right' : 'left';
    };

    const buildSideRule = (
      fromRoleIdx, toRoleIdx, fromType, toType,
      sameRow, sameActivityHasPD, processColsThisRow = [], decisionColsThisRow = [],
      isNoBranch = false, partnerInfo = null,
      toNextActivity = false,
    ) => {
      if (toType === 'decision') {
        return [toRoleIdx > fromRoleIdx ? 'right' : (toRoleIdx < fromRoleIdx ? 'left' : 'bottom'), 'top'];
      }
      if (sameActivityHasPD && fromType === 'decision' && partnerInfo !== null) {
        const processLeft = partnerInfo.processLeftOfDecision === true;
        const inSameRowProcesses = processColsThisRow.includes(toRoleIdx);
        if (inSameRowProcesses && sameRow) {
          if (processLeft) {
            return [isNoBranch ? 'bottom' : 'right',
                    isNoBranch ? 'bottom' : (toRoleIdx > fromRoleIdx ? 'left' : 'right')];
          }
          return [isNoBranch ? 'bottom' : 'left',
                  isNoBranch ? 'bottom' : (toRoleIdx > fromRoleIdx ? 'left' : 'right')];
        }
        if (!inSameRowProcesses && isNoBranch && !sameRow) {
          return [processLeft ? 'right' : 'left', 'top'];
        }
      }
      if (fromType === 'decision') {
        const exit = toRoleIdx > fromRoleIdx ? 'right' : (toRoleIdx < fromRoleIdx ? 'left' : 'bottom');
        const entry = (exit === 'right') ? 'left' : (exit === 'left') ? 'right' : 'top';
        const res = [exit, entry];
        if (toNextActivity) res[1] = 'top';
        return res;
      }
      if (toRoleIdx > fromRoleIdx) {
        const res = ['right', 'left'];
        if (toNextActivity) res[1] = 'top';
        return res;
      }
      if (toRoleIdx < fromRoleIdx) {
        const res = ['left', 'right'];
        if (toNextActivity) res[1] = 'top';
        return res;
      }
      const res = ['bottom', 'top'];
      if (toNextActivity) res[1] = 'top';
      return res;
    };

    const findDecisionPartnerNode = (nodes, decisionExecKey) => {
      const processNodes = nodes.filter((n) => ['process','start','end'].includes(n.type));
      const decisionNode = nodes.find((n) => n.executor_key === decisionExecKey);
      if (!decisionNode) return null;
      const decisionCol = getRoleIndex(decisionExecKey);
      let nearestProcess = null;
      let nearestDist = null;
      let nearestCol = null;
      for (const p of processNodes) {
        const pc = getRoleIndex(p.executor_key);
        const d = Math.abs(pc - decisionCol);
        if (nearestDist === null || d < nearestDist) {
          nearestDist = d;
          nearestProcess = p;
          nearestCol = pc;
        }
      }
      if (nearestProcess === null) return null;
      return {
        process: nearestProcess,
        processExecKey: String(nearestProcess.executor_key),
        processCol: nearestCol,
        processLeftOfDecision: nearestCol < decisionCol,
        decisionCol,
      };
    };

    activities.forEach((activity, rowIndex) => {
      const nodes = Array.isArray(activity.flow_nodes) ? activity.flow_nodes : [];

      const hasProcessInThisRow = nodes.some((n) => ['process','start','end'].includes(n.type));
      const hasDecisionInThisRow = nodes.some((n) => n.type === 'decision');
      const sameActivityHasPD = hasProcessInThisRow && hasDecisionInThisRow;
      const processColsThisRow = nodes
        .filter((n) => ['process','start','end'].includes(n.type))
        .map((n) => getRoleIndex(n.executor_key));
      const decisionColsThisRow = nodes
        .filter((n) => n.type === 'decision')
        .map((n) => getRoleIndex(n.executor_key));

      for (let nodeIndex = 0; nodeIndex < nodes.length; nodeIndex += 1) {
        const currentNode = nodes[nodeIndex];
        const isDecision = currentNode.type === 'decision';
        const hasExplicitYesTarget = isDecision && hasNumericTarget(currentNode.yes_target);
        const hasExplicitNoTarget = isDecision && hasNumericTarget(currentNode.no_target);
        let decisionYExitSide = null;

        if (isDecision && hasExplicitYesTarget) {
          const yTargetIdx = Number(currentNode.yes_target) - 1;
          const yExec = String(currentNode.yes_target_executor_key || '');
          const yTargetMeta = firstTargetMeta(yTargetIdx, yExec);
          if (yTargetMeta) {
            const toKey = `${yTargetIdx}-${yTargetMeta.node.executor_key}`;
            if (cellCoordinates[toKey]) {
              const toRoleIdx = getRoleIndex(yTargetMeta.node.executor_key);
              const fromRoleIdx = getRoleIndex(currentNode.executor_key);
              const sameRow = yTargetIdx === rowIndex;
              const toType = yTargetMeta.node.type;
              const fromType = currentNode.type;

              const tIdx = hasExplicitNoTarget ? (Number(currentNode.no_target) - 1) : null;
              const tExecKey = hasExplicitNoTarget ? String(currentNode.no_target_executor_key || '') : null;
              const tIsSameActivity = (tIdx !== null && tIdx === rowIndex);
              const tToPrior = (tIdx !== null && !tIsSameActivity && tIdx < rowIndex);
              let partner = null;
              if (sameActivityHasPD) partner = findDecisionPartnerNode(nodes, currentNode.executor_key);
              let tBackToPartnerProcess = false;
              if (partner && tIsSameActivity && tExecKey === partner.processExecKey) {
                tBackToPartnerProcess = true;
              }

              let [yExit, yEntry] = buildSideRule(
                fromRoleIdx, toRoleIdx, fromType, toType,
                sameRow, sameActivityHasPD, processColsThisRow, decisionColsThisRow,
                false, partner
              );
              let [tExit, tEntry] = [null, null];
              if (hasExplicitNoTarget && tIdx !== null) {
                const tMeta = firstTargetMeta(tIdx, tExecKey);
                if (tMeta) {
                  const tToRoleIdx = getRoleIndex(tMeta.node.executor_key);
                  const tFromRoleIdx = fromRoleIdx;
                  const tSameRow = tIdx === rowIndex;
                  const tToType = tMeta.node.type;
                  [tExit, tEntry] = buildSideRule(
                    tFromRoleIdx, tToRoleIdx, fromType, tToType,
                    tSameRow, sameActivityHasPD, processColsThisRow, decisionColsThisRow,
                    true, partner
                  );
                }
              }

              if (sameActivityHasPD && partner) {
                if (tBackToPartnerProcess) {
                  // Point 2 / 4: T BALIK ke Process (partner) → T dari BOTTOM decision
                  // Y dari KANAN (Process LEFT) atau KIRI (Process RIGHT)
                  if (partner.processLeftOfDecision) {
                    yExit = 'right';
                  } else {
                    yExit = 'left';
                  }
                  tExit = 'bottom';
                  tEntry = 'bottom';
                } else if (tToPrior) {
                  // Point 3 / 5: T ke KEGIATAN SEBELUMNYA → T dari KANAN (P-left) atau KIRI (P-right)
                  // Y dari BOTTOM ke kegiatan berikutnya
                  if (partner.processLeftOfDecision) {
                    tExit = 'right';
                  } else {
                    tExit = 'left';
                  }
                  tEntry = 'top';
                  yExit = 'bottom';
                  yEntry = 'top';
                } else {
                  // T ke kegiatan BERIKUTNYA atau target lain → default pola simetris
                  if (partner.processLeftOfDecision) {
                    tExit = 'left';
                  } else {
                    tExit = 'right';
                  }
                  tEntry = 'top';
                  yExit = 'bottom';
                  yEntry = 'top';
                }

                // ATURAN UTAMA: Prioritaskan TOP untuk row di bawah, FALLBACK ke SIDE entry (kanan/kiri) jika berpotensi tabrakan
                // (jarak kolom > 1 ATAU ada Decision node DI ANTARA source & target yang pakai horizontal lane)
                if (yTargetIdx > rowIndex) {
                  const yDB = decBetween(decisionColsThisRow, fromRoleIdx, toRoleIdx);
                  yEntry = pickEntrySide(fromRoleIdx, toRoleIdx, true, yDB, toType);
                }
                if (hasExplicitNoTarget && tIdx !== null && tIdx > rowIndex && tEntry !== null) {
                  const tMetaT = firstTargetMeta(tIdx, tExecKey);
                  const tToRoleIdx = tMetaT ? getRoleIndex(tMetaT.node.executor_key) : toRoleIdx;
                  const tType = tMetaT ? tMetaT.node.type : 'process';
                  const tDB = decBetween(decisionColsThisRow, fromRoleIdx, tToRoleIdx);
                  tEntry = pickEntrySide(fromRoleIdx, tToRoleIdx, true, tDB, tType);
                }
                // Same-row Y ke Process: gunakan LEFT/RIGHT entry (bukan top/bottom kecuali partner-back)
                if (sameRow && toType !== 'decision') {
                  if (!(tBackToPartnerProcess && false)) {
                    yEntry = (toRoleIdx > fromRoleIdx) ? 'left' : 'right';
                  }
                }
              } else {
                // BUKAN same-activity PD-row
                if (yTargetIdx > rowIndex) {
                  const yDB2 = decBetween(decisionColsThisRow, fromRoleIdx, toRoleIdx);
                  yEntry = pickEntrySide(fromRoleIdx, toRoleIdx, true, yDB2, toType);
                }
                if (hasExplicitNoTarget && tIdx !== null && tIdx > rowIndex && tEntry !== null) {
                  const tMetaT2 = firstTargetMeta(tIdx, tExecKey);
                  const tToRoleIdx2 = tMetaT2 ? getRoleIndex(tMetaT2.node.executor_key) : toRoleIdx;
                  const tType2 = tMetaT2 ? tMetaT2.node.type : 'process';
                  const tDB2 = decBetween(decisionColsThisRow, fromRoleIdx, tToRoleIdx2);
                  tEntry = pickEntrySide(fromRoleIdx, tToRoleIdx2, true, tDB2, tType2);
                }
                if (yTargetIdx === rowIndex && toType !== 'decision') {
                  yEntry = (toRoleIdx > fromRoleIdx) ? 'left' : 'right';
                }
              }

              // KHUSUS DECISION: bila cabang Y menuju node di BARIS YANG SAMA,
              // garis Y WAJIB keluar dari SISI HORIZONTAL (kiri/kanan) mengarah ke
              // target — bukan dari bawah — supaya tidak bertumpuk dengan cabang T.
              if (sameRow && toType !== 'decision') {
                yExit = (toRoleIdx > fromRoleIdx) ? 'right'
                  : (toRoleIdx < fromRoleIdx ? 'left' : yExit);
                yEntry = (toRoleIdx > fromRoleIdx) ? 'left' : 'right';
              }

              decisionYExitSide = yExit;

              drawConnectorV2(rowIndex, currentNode.executor_key, yTargetIdx, yTargetMeta.node.executor_key, yExit, yEntry, 'Y');
            }
          }
        }

        if (isDecision && hasExplicitNoTarget) {
          const tTargetIdx = Number(currentNode.no_target) - 1;
          const tExec = String(currentNode.no_target_executor_key || '');
          const tTargetMeta = firstTargetMeta(tTargetIdx, tExec);
          if (tTargetMeta) {
            const toKey = `${tTargetIdx}-${tTargetMeta.node.executor_key}`;
            if (cellCoordinates[toKey]) {
              const toRoleIdx = getRoleIndex(tTargetMeta.node.executor_key);
              const fromRoleIdx = getRoleIndex(currentNode.executor_key);
              const sameRow = tTargetIdx === rowIndex;
              const toType = tTargetMeta.node.type;
              const fromType = currentNode.type;

              let partner = null;
              if (sameActivityHasPD) partner = findDecisionPartnerNode(nodes, currentNode.executor_key);
              let tBackToPartnerProcess = false;
              if (partner && sameRow && tExec === partner.processExecKey) {
                tBackToPartnerProcess = true;
              }

              let [tExit, tEntry] = buildSideRule(
                fromRoleIdx, toRoleIdx, fromType, toType,
                sameRow, sameActivityHasPD, processColsThisRow, decisionColsThisRow,
                true, partner
              );

              if (sameActivityHasPD && partner) {
                if (tBackToPartnerProcess) {
                  // POINT 2/4: T BALIK ke Process → T dari BOTTOM decision, entry di BOTTOM Process
                  tExit = 'bottom';
                  tEntry = 'bottom';
                } else if (!sameRow && tTargetIdx < rowIndex) {
                  // POINT 3/5: T ke LUAR KEGIATAN SEBELUMNYA (baris ATAS).
                  // Masuk dari SISI yang menghadap sumber agar tidak menumpuk dengan
                  // panah sekuensial yang sudah masuk dari ATAS node tujuan.
                  tExit = partner.processLeftOfDecision ? 'right' : 'left';
                  tEntry = 'top';
                  const tPriorMeta = firstTargetMeta(tTargetIdx, tExec);
                  const tPriorRoleIdx = tPriorMeta ? getRoleIndex(tPriorMeta.node.executor_key) : -1;
                  if (
                    tPriorMeta
                    && tPriorMeta.node.type !== 'decision'
                    && tPriorRoleIdx !== -1
                    && tPriorRoleIdx !== fromRoleIdx
                  ) {
                    tEntry = tPriorRoleIdx > fromRoleIdx ? 'left' : 'right';
                  }
                } else if (!sameRow && tTargetIdx > rowIndex) {
                  // T ke row BAWAH: coba TOP dulu, fallback ke SIDE jika berpotensi tabrakan
                  tExit = partner.processLeftOfDecision ? 'left' : 'right';
                  const tDBT = decBetween(decisionColsThisRow, fromRoleIdx, toRoleIdx);
                  tEntry = pickEntrySide(fromRoleIdx, toRoleIdx, true, tDBT, toType);
                } else if (sameRow && toType !== 'decision') {
                  // T ke Process DI KEGIATAN YANG SAMA (bukan partner-back): entry LEFT/RIGHT
                  tEntry = (toRoleIdx > fromRoleIdx) ? 'left' : 'right';
                }
              } else if (!sameActivityHasPD) {
                const track = ensureSlotTracker(rowIndex);
                const fromCell = track[currentNode.executor_key];
                if (fromCell && fromCell[tExit] && fromCell[tExit].count > 0) {
                  const alts = ['right', 'left', 'bottom', 'top'];
                  for (const alt of alts) {
                    if (!fromCell[alt] || fromCell[alt].count === 0) { tExit = alt; break; }
                  }
                }
                if (tTargetIdx > rowIndex) {
                  const tDBT2 = decBetween(decisionColsThisRow, fromRoleIdx, toRoleIdx);
                  tEntry = pickEntrySide(fromRoleIdx, toRoleIdx, true, tDBT2, toType);
                } else if (sameRow && toType !== 'decision') {
                  tEntry = (toRoleIdx > fromRoleIdx) ? 'left' : 'right';
                } else if (tExit === 'top' || tExit === 'bottom') {
                  tEntry = 'top';
                } else {
                  tEntry = tExit === 'right' ? 'left' : 'right';
                }
              }

              // Fallback tabrakan final untuk cross-row: gunakan pickEntrySide
              if (!sameRow && tTargetIdx > rowIndex) {
                const tDBT3 = decBetween(decisionColsThisRow, fromRoleIdx, toRoleIdx);
                tEntry = pickEntrySide(fromRoleIdx, toRoleIdx, true, tDBT3, toType);
              }

              // Jangan sampai cabang T keluar dari sisi yang SAMA dengan cabang Y.
              // Jika bertabrakan, pindahkan cabang T ke sisi kosong yang mengarah
              // ke target (horizontal) atau ke bawah.
              if (decisionYExitSide !== null && tExit === decisionYExitSide) {
                const tBaseRole = getRoleIndex(currentNode.executor_key);
                const tTowardTarget = toRoleIdx > tBaseRole ? 'right'
                  : (toRoleIdx < tBaseRole ? 'left' : null);
                const tCandidates = [];
                if (tTowardTarget) tCandidates.push(tTowardTarget);
                if (tTargetIdx > rowIndex) tCandidates.push('bottom');
                tCandidates.push('right', 'left', 'bottom');
                for (const cand of tCandidates) {
                  if (cand !== decisionYExitSide) { tExit = cand; break; }
                }
              }

              drawConnectorV2(rowIndex, currentNode.executor_key, tTargetIdx, tTargetMeta.node.executor_key, tExit, tEntry, 'T');
            }
          }
        }

        if (nodeIndex < nodes.length - 1) {
          const nextNode = nodes[nodeIndex + 1];
          if (currentNode.executor_key === nextNode.executor_key) continue;
          // Khusus decision: tidak digambar garis otomatis ke node berikutnya di
          // kegiatan yang sama (berbeda dengan node biasa), agar ruang untuk garis
          // cabang Y/T tetap cukup dan tidak bertumpuk.
          if (isDecision) continue;

          const fromKeyC = `${rowIndex}-${currentNode.executor_key}`;
          const toKeyC = `${rowIndex}-${nextNode.executor_key}`;
          const fromC = cellCoordinates[fromKeyC];
          const toC = cellCoordinates[toKeyC];
          if (!fromC || !toC) continue;
          if (fromC.page !== toC.page) continue;

          const toRoleIdx = getRoleIndex(nextNode.executor_key);
          const fromRoleIdx = getRoleIndex(currentNode.executor_key);
          const nextType = nextNode.type;
          const curType = currentNode.type;

          let [exitSide, entrySide] = buildSideRule(
            fromRoleIdx, toRoleIdx, curType, nextType,
            true, sameActivityHasPD, processColsThisRow, decisionColsThisRow,
            false, null
          );

          if (nextType !== 'decision' && sameActivityHasPD) {
            entrySide = (toRoleIdx > fromRoleIdx) ? 'left' : 'right';
          }

          const label = curType === 'decision' ? 'Y' : null;
          drawConnectorV2(rowIndex, currentNode.executor_key, rowIndex, nextNode.executor_key, exitSide, entrySide, label);
        }
      }

      if (rowIndex < activities.length - 1) {
        const nodes = Array.isArray(activity.flow_nodes) ? activity.flow_nodes : [];
        const nextActivity = activities[rowIndex + 1];
        const nextNodes = Array.isArray(nextActivity.flow_nodes) ? nextActivity.flow_nodes : [];
        if (nodes.length === 0 || nextNodes.length === 0) return;

        const lastNode = nodes[nodes.length - 1];
        const firstNextNode = nextNodes[0];
        const fromKeyC = `${rowIndex}-${lastNode.executor_key}`;
        const toKeyC = `${rowIndex + 1}-${firstNextNode.executor_key}`;
        const fromC = cellCoordinates[fromKeyC];
        const toC = cellCoordinates[toKeyC];
        if (!fromC || !toC) return;

        const hasExplicitYesTarget = lastNode.type === 'decision' && hasNumericTarget(lastNode.yes_target);
        if (hasExplicitYesTarget) return;
        if (fromC.page !== toC.page) return;

        const fx = fromC.x + (fromC.w / 2);
        const fy = fromC.y + (fromC.h / 2);
        const tx = toC.x + (toC.w / 2);
        const ty = toC.y + (toC.h / 2);
        const fromOffsets = shapeEdgeOffsets(lastNode.type, lastNode.label || '');
        const toOffsets = shapeEdgeOffsets(firstNextNode.type, firstNextNode.label || '');
        const startYEdge = fy + fromOffsets.bottom;
        const endYEdge = ty - toOffsets.top;
        const rowBottomY = fromC.y + fromC.h - 2.5;
        const sourceRoleIdx = getRoleIndex(lastNode.executor_key);
        const targetRoleIdx = getRoleIndex(firstNextNode.executor_key);

        doc.setPage(fromC.page);
        setLineStyle();

        const distDefaultConn = Math.abs(sourceRoleIdx - targetRoleIdx);
        const decBtwDef = decBetween(decisionColsThisRow, sourceRoleIdx, targetRoleIdx);
        const useSideEntryDefault = (sourceRoleIdx !== targetRoleIdx) && (String(firstNextNode.type || '').toLowerCase() !== 'decision') && (distDefaultConn > 1 || decBtwDef > 0);

        if (lastNode.type === 'decision') {
          const exitSideDec = targetRoleIdx >= sourceRoleIdx ? 'right' : 'left';
          const labelXOffset = exitSideDec === 'right' ? 2.8 : -2.8;
          const lx = fx + labelXOffset;
          const ly = startYEdge + 1.8;
          queueBranchLabel('Y', lx, ly, 'exact');
        }

        if (process.env.SOP_DEBUG_SEG) __dbg.ctx = `raw-default row${rowIndex}->${rowIndex + 1}`;
        if (!useSideEntryDefault) {
          if (lastNode.executor_key === firstNextNode.executor_key) {
            const preShapeY = endYEdge - 2.4;
            doc.line(fx, startYEdge, fx, preShapeY);
            doc.line(fx, preShapeY, fx, endYEdge + ARROW_PENETRATE_MM);
            drawArrow(fx, endYEdge + ARROW_PENETRATE_MM, 'down');
          } else {
            doc.line(fx, startYEdge, fx, rowBottomY);
            if (Math.abs(tx - fx) > 0.1) {
              doc.line(fx, rowBottomY, tx, rowBottomY);
            }
            const preShapeY = endYEdge - 2.4;
            doc.line(tx, rowBottomY, tx, preShapeY);
            doc.line(tx, preShapeY, tx, endYEdge + ARROW_PENETRATE_MM);
            drawArrow(tx, endYEdge + ARROW_PENETRATE_MM, 'down');
          }
        } else {
          const defEntrySide = pickEntrySide(sourceRoleIdx, targetRoleIdx, true, decBtwDef, firstNextNode.type);
          drawConnectorV2(
            rowIndex, lastNode.executor_key,
            rowIndex + 1, firstNextNode.executor_key,
            'bottom', defEntrySide, null
          );
        }
      }
    });
  };

  const drawCrossPageFlow = () => {
    activities.forEach((activity, rowIndex) => {
      if (rowIndex >= activities.length - 1) return;

      const nodes = Array.isArray(activity.flow_nodes) ? activity.flow_nodes : [];
      const nextActivity = activities[rowIndex + 1];
      const nextNodes = Array.isArray(nextActivity.flow_nodes) ? nextActivity.flow_nodes : [];
      if (nodes.length === 0 || nextNodes.length === 0) return;

      const lastNode = nodes[nodes.length - 1];
      const firstNextNode = nextNodes[0];
      const fromKey = `${rowIndex}-${lastNode.executor_key}`;
      const toKey = `${rowIndex + 1}-${firstNextNode.executor_key}`;
      const from = cellCoordinates[fromKey];
      const to = cellCoordinates[toKey];
      if (!from || !to) return;

      if (from.page === to.page) return;

      const hasExplicitYesTarget = lastNode.type === 'decision' && hasNumericTarget(lastNode.yes_target);
      if (hasExplicitYesTarget) return;

      if (process.env.SOP_DEBUG_SEG) __dbg.ctx = `xp-std row${rowIndex}->${rowIndex + 1}`;

      acquireSlot(rowIndex, lastNode.executor_key, 'bottom');
      acquireSlot(rowIndex + 1, firstNextNode.executor_key, 'top');

      const fx = from.x + (from.w / 2);
      const fy = from.y + (from.h / 2);
      const tx = to.x + (to.w / 2);
      const ty = to.y + (to.h / 2);
      const fromOffsets = shapeEdgeOffsets(lastNode.type, lastNode.label || '');
      const toOffsets = shapeEdgeOffsets(firstNextNode.type, firstNextNode.label || '');
      const startYEdge = fy + fromOffsets.bottom;
      const endYEdge = ty - toOffsets.top;
      const fromCellBottom = from.y + from.h;
      const toCellTop = to.y;
      const sourceRoleIdx = getRoleIndex(lastNode.executor_key);
      const targetRoleIdx = getRoleIndex(firstNextNode.executor_key);

      doc.setPage(from.page);
      setLineStyle();
      if (lastNode.type === 'decision') {
        const sourceRoleIdx2 = getRoleIndex(lastNode.executor_key);
        const targetRoleIdx2 = getRoleIndex(firstNextNode.executor_key);
        const exitSide2 = targetRoleIdx2 >= sourceRoleIdx2 ? 'right' : 'left';
        const labelXOffset2 = exitSide2 === 'right' ? 2.8 : -2.8;
        const lx = fx + labelXOffset2;
        const ly = startYEdge + 1.8;
        queueBranchLabel('Y', lx, ly, 'exact');
      }

      const sameColumn = Math.abs(tx - fx) < 0.1;

      doc.setPage(from.page);
      setLineStyle();
      if (sameColumn) {
        // Kolom shape tujuan sama dengan kolom sumber: cukup lurus ke bawah sampai
        // batas bawah baris, lalu lanjut lurus lagi di halaman berikutnya.
        doc.line(fx, startYEdge, fx, fromCellBottom);
      } else {
        // Kolom berbeda: belok dulu di halaman sumber menuju kolom shape tujuan, baru
        // lurus ke bawah sampai batas baris. Dengan begitu garis di halaman berikutnya
        // lanjut lurus di kolom yang sama (tidak tampak "melompat" antar kolom).
        const laneY = Math.max(startYEdge + 1.5, fromCellBottom - 2.2);
        doc.line(fx, startYEdge, fx, laneY);
        doc.line(fx, laneY, tx, laneY);
        doc.line(tx, laneY, tx, fromCellBottom);
      }

      doc.setPage(to.page);
      setLineStyle();
      const preShapeY = endYEdge - 2.4;
      doc.line(tx, toCellTop, tx, preShapeY);
      doc.line(tx, preShapeY, tx, endYEdge + ARROW_PENETRATE_MM);
      drawArrow(tx, endYEdge + ARROW_PENETRATE_MM, 'down');
    });

    activities.forEach((activity, rowIndex) => {
      const nodes = Array.isArray(activity.flow_nodes) ? activity.flow_nodes : [];
      for (let nodeIndex = 0; nodeIndex < nodes.length; nodeIndex += 1) {
        const currentNode = nodes[nodeIndex];
        if (currentNode.type !== 'decision') continue;

        const fromKey = `${rowIndex}-${currentNode.executor_key}`;
        const from = cellCoordinates[fromKey];
        if (!from) continue;

        const fromOffsets = shapeEdgeOffsets(currentNode.type, currentNode.label || '');
        const fx = from.x + (from.w / 2);
        const fy = from.y + (from.h / 2);
        const sourceRoleIdx = getRoleIndex(currentNode.executor_key);

        const branchTargets = [
          { label: 'Y', targetIndex: Number(currentNode.yes_target || 0) - 1, targetExecutorKey: currentNode.yes_target_executor_key || '' },
          { label: 'T', targetIndex: Number(currentNode.no_target || 0) - 1, targetExecutorKey: currentNode.no_target_executor_key || '' },
        ];

        branchTargets.forEach((branch) => {
          if (!hasNumericTarget(branch.targetIndex + 1)) return;
          const targetMeta = firstTargetMeta(branch.targetIndex, branch.targetExecutorKey);
          if (!targetMeta) return;
          const to = cellCoordinates[targetMeta.key];
          if (!to) return;
          if (from.page === to.page) return;

          const targetExec = targetMeta.node.executor_key;
          const targetRoleIdx = getRoleIndex(targetExec);
          const sameRow = branch.targetIndex === rowIndex;
          const isBackward = to.page < from.page;

          // Tentukan sisi keluar. Untuk baris PD (Decision + Process sebaris), arahkan
          // keluar MENJAUHI process partner agar tidak menumpuk dengan jalur cabang lain.
          const isPDRow = nodes.some((n) => ['process', 'start', 'end'].includes(n.type))
            && nodes.some((n) => n.type === 'decision');
          let partnerLeft = null;
          if (isPDRow) {
            const procCols = nodes
              .filter((n) => ['process', 'start', 'end'].includes(n.type))
              .map((n) => getRoleIndex(n.executor_key));
            let nearest = null;
            let best = Infinity;
            for (const pc of procCols) {
              const d = Math.abs(pc - sourceRoleIdx);
              if (d < best) { best = d; nearest = pc; }
            }
            if (nearest !== null && nearest !== sourceRoleIdx) partnerLeft = nearest < sourceRoleIdx;
          }
          let exitSide;
          if (partnerLeft !== null) {
            exitSide = partnerLeft ? 'right' : 'left';
          } else {
            exitSide = targetRoleIdx > sourceRoleIdx ? 'right' : (targetRoleIdx < sourceRoleIdx ? 'left' : 'bottom');
          }
          const track = ensureSlotTracker(rowIndex);
          const fromCell = track[currentNode.executor_key];
          if (fromCell && fromCell[exitSide] && fromCell[exitSide].count > 0) {
            for (const alt of ['right', 'left', 'bottom', 'top']) {
              if (!fromCell[alt] || fromCell[alt].count === 0) { exitSide = alt; break; }
            }
          }
          acquireSlot(rowIndex, currentNode.executor_key, exitSide);
          const targetEntrySlot = acquireSlot(branch.targetIndex, targetExec, isBackward ? 'bottom' : 'top');

          const tx = to.x + (to.w / 2);
          const ty = to.y + (to.h / 2);
          const targetNode = targetMeta.node;
          const targetOffsets = shapeEdgeOffsets(targetNode.type, targetNode.label || '');
          const targetTop = ty - targetOffsets.top;
          const targetBottom = ty + targetOffsets.bottom;
          const fromCellBottom = from.y + from.h;
          const fromCellTop = from.y;
          const toCellTop = to.y;
          const toCellBottom = to.y + to.h;

          const isVerticalExit = exitSide === 'top' || exitSide === 'bottom';
          const startP = pointOnSide(exitSide, 'mid', fx, fy, fromOffsets);
          const straightStep = 2.2;
          const dirSign = { right: 1, left: -1, top: -1, bottom: 1 };
          let stepX = startP.x;
          let stepY = startP.y;
          if (!isVerticalExit) stepX += dirSign[exitSide] * straightStep;
          else stepY += dirSign[exitSide] * straightStep;
          // SNAKE: stepX/stepY menjauhi border cell from
          const fCellRight = from.x + from.w;
          const fCellLeft  = from.x;
          const fCellBot    = from.y + from.h;
          const fCellTop    = from.y;
          if (!isVerticalExit && exitSide === 'right' && stepX >= (fCellRight - 0.8) && stepX <= (fCellRight + 1.2)) { stepX = fCellRight + 1.8; }
          if (!isVerticalExit && exitSide === 'left'  && stepX <= (fCellLeft  + 0.8) && stepX >= (fCellLeft  - 1.2)) { stepX = fCellLeft  - 1.8; }
          if (isVerticalExit  && exitSide === 'bottom'&& stepY >= (fCellBot   - 0.8) && stepY <= (fCellBot   + 1.2)) { stepY = fCellBot   + 1.8; }
          if (isVerticalExit  && exitSide === 'top'   && stepY <= (fCellTop   + 0.8) && stepY >= (fCellTop   - 1.2)) { stepY = fCellTop   - 1.8; }
          // Cegah garis keluar horizontal menembus tepi kiri area Pelaksana
          // (masuk kolom Kegiatan) — khusus decision di kolom paling kiri.
          if (!isVerticalExit && stepX < pelaksanaLeftX + 1.0) stepX = pelaksanaLeftX + 1.0;

          doc.setPage(from.page);
          setLineStyle();
          if (process.env.SOP_DEBUG_SEG) __dbg.ctx = `xp-branch row${rowIndex}-${currentNode.executor_key} ${branch.label} exit=${exitSide}`;
          // Label posisi dekat exit shape, menjauhi border cell dan garis konektor
          let lx = startP.x, ly = startP.y;
          const fCRight = from.x + from.w;
          const fCLeft  = from.x;
          const fCBot   = from.y + from.h;
          if (!isVerticalExit) {
            lx = startP.x + (dirSign[exitSide] * 4.0);
            const maxSafeX = fCRight + 3.4;
            const minSafeX = fCLeft - 4.0;
            if (lx > maxSafeX) lx = maxSafeX;
            if (lx < minSafeX) lx = minSafeX;
            ly = startP.y + (isBackward ? -2.8 : 2.8);
            // Jika label jatuh ke kolom Kegiatan (kiri area Pelaksana), pindahkan
            // ke atas garis keluar di dalam kolom Pelaksana paling kiri.
            if (lx < pelaksanaLeftX + 1.0) {
              lx = pelaksanaLeftX + 3.0;
              ly = startP.y + (isBackward ? -3.6 : 3.6);
            }
          } else {
            lx = startP.x + 4.0;
            ly = startP.y + (isBackward ? -1.2 : 1.2);
            const maxSafeY = fCBot - 1.2;
            if (ly > maxSafeY) ly = maxSafeY;
          }
          queueBranchLabel(branch.label, lx, ly, 'exact');

          doc.line(startP.x, startP.y, stepX, stepY);
          if (isBackward) {
            // Lintas halaman MUNDUR (mis. Kegiatan 11 -> 9): cermin dari koneksi MAJU.
            // Koneksi maju: keluar di TEPI BAWAH baris sumber -> masuk di TEPI ATAS baris
            // target. Untuk arah mundur dibalik: keluar di TEPI ATAS baris sumber, belok
            // horizontal sejajar kolom target, lalu pada halaman target masuk dari TEPI
            // BAWAH baris target menuju sisi bawah shape. Dengan konvensi ini garis tidak
            // menggantung di tengah halaman dan tidak memotong baris kegiatan lain.
            // Titik masuk memakai slot sisi "bottom" agar tidak menumpuk dengan garis
            // sekuensial yang keluar dari titik tengah bawah shape yang sama.
            const entryPoint = pointOnSide('bottom', targetEntrySlot, tx, ty, targetOffsets);
            const entryX = entryPoint.x;
            const exitLaneY = Math.min(stepY - 1.0, fromCellTop + 2.0);
            doc.line(stepX, stepY, stepX, exitLaneY);
            if (Math.abs(entryX - stepX) > 0.1) {
              doc.line(stepX, exitLaneY, entryX, exitLaneY);
            }
            doc.line(entryX, exitLaneY, entryX, fromCellTop);
            doc.setPage(to.page);
            setLineStyle();
            // Titik awal segmen masuk di halaman target memakai TEPI BAWAH area tabel
            // pada halaman itu (bukan tepi bawah baris target) agar garis tampak
            // menyambung dari batas halaman seperti konvensi koneksi MAJU. Bila baris
            // target kebetulan baris terakhir halaman, nilainya sama dengan toCellBottom.
            let pageContentBottom = 0;
            for (const cell of Object.values(cellCoordinates)) {
              if (cell && cell.page === to.page) {
                pageContentBottom = Math.max(pageContentBottom, cell.y + cell.h);
              }
            }
            if (pageContentBottom <= 0) pageContentBottom = toCellBottom;
            const preShapeY = targetBottom + 3.2;
            const entryStartY = Math.max(pageContentBottom, preShapeY + 0.5);
            doc.line(entryX, entryStartY, entryX, preShapeY);
            doc.line(entryX, preShapeY, entryX, targetBottom - ARROW_PENETRATE_MM);
            drawArrow(entryX, targetBottom - ARROW_PENETRATE_MM, 'up');
          } else {
            const laneY = Math.min(stepY, fromCellBottom - 2);
            doc.line(stepX, stepY, stepX, laneY);
            const crossTargetX = exitSide === 'left' || (exitSide !== 'right' && targetRoleIdx < sourceRoleIdx)
              ? Math.min(stepX, tx + 5)
              : Math.max(stepX, tx - 5);
            if (Math.abs(stepX - crossTargetX) > 0.1) {
              doc.line(stepX, laneY, crossTargetX, laneY);
            }
            doc.line(crossTargetX, laneY, crossTargetX, fromCellBottom);
            doc.setPage(to.page);
            setLineStyle();
            const preShapeY = targetTop - 3.2;
            doc.line(tx, toCellTop, tx, preShapeY);
            doc.line(tx, preShapeY, tx, targetTop + ARROW_PENETRATE_MM);
            drawArrow(tx, targetTop + ARROW_PENETRATE_MM, 'down');
          }
        });
      }
    });
  };

  drawSamePageFlow();
  drawCrossPageFlow();

  // Gambar seluruh label cabang Y/T di paling akhir agar tidak tertimpa garis.
  branchLabelQueue.forEach((item) => {
    doc.setPage(item.page);
    drawBranchLabel(item.label, item.x, item.y, item.side);
  });
};

const coverEndY = drawPageOne();
drawActivityTableAndFlows(coverEndY);

fs.mkdirSync(path.dirname(outputPath), { recursive: true });
fs.writeFileSync(outputPath, Buffer.from(doc.output('arraybuffer')));

if (process.env.SOP_DEBUG_SEG) {
  const LIM = __dbg.pelaksanaLeftX;
  const pointBoxDist = (px, py, b) => {
    const dx = Math.max(b.l - px, 0, px - b.r);
    const dy = Math.max(b.t - py, 0, py - b.b);
    return Math.hypot(dx, dy);
  };
  const segBoxDist = (x1, y1, x2, y2, b) => {
    let d = Math.min(pointBoxDist(x1, y1, b), pointBoxDist(x2, y2, b));
    for (let i = 1; i < 40; i++) {
      const t = i / 40;
      d = Math.min(d, pointBoxDist(x1 + ((x2 - x1) * t), y1 + ((y2 - y1) * t), b));
    }
    return d;
  };
  const shapeEdges = (s) => {
    if (s.type === 'decision') {
      const pts = [[s.cx + s.size, s.cy], [s.cx, s.cy - s.vSize], [s.cx - s.size, s.cy], [s.cx, s.cy + s.vSize]];
      return pts.map((p, i) => [p, pts[(i + 1) % pts.length]]);
    }
    const h = s.type === 'startend' ? s.size / 2 : s.size / 2;
    const c = [[s.cx - s.size, s.cy - h], [s.cx + s.size, s.cy - h], [s.cx + s.size, s.cy + h], [s.cx - s.size, s.cy + h]];
    return c.map((p, i) => [p, c[(i + 1) % c.length]]);
  };

  const kegiatanViol = __dbg.segs.filter((sg) => sg.phase === 'flow' && Math.min(sg.x1, sg.x2) < LIM - 0.4);
  console.log('=== PELANGGARAN KOLOM KEGIATAN (minX < ' + LIM.toFixed(2) + ') ===');
  console.log('jumlah:', kegiatanViol.length);
  kegiatanViol.slice(0, 40).forEach((sg) => console.log('  SEG', JSON.stringify(sg)));

  console.log('=== LABEL MENABRAK GARIS SHAPE (jarak < 0.6mm) ===');
  let collisions = 0;
  __dbg.labels.forEach((lb) => {
    const box = { l: lb.cx - lb.hw, r: lb.cx + lb.hw, t: lb.cy - lb.hh, b: lb.cy + lb.hh };
    let best = Infinity;
    let bestShape = null;
    shapeRegistry.forEach((sh) => {
      if (sh.page !== lb.page) return;
      shapeEdges(sh).forEach(([a, c]) => {
        const d = segBoxDist(a[0], a[1], c[0], c[1], box);
        if (d < best) { best = d; bestShape = sh; }
      });
    });
    if (best < 0.6) {
      collisions++;
      console.log('  HIT', JSON.stringify({
        label: lb.label, page: lb.page, lx: +lb.cx.toFixed(2), ly: +lb.cy.toFixed(2),
        dist: +best.toFixed(2), shapeType: bestShape?.type, shapeX: +bestShape?.cx.toFixed(2), shapeY: +bestShape?.cy.toFixed(2),
      }));
    }
  });
  console.log('jumlah label menabrak:', collisions);

  console.log('=== LABEL MENABRAK GARIS KONEKTOR (jarak < 0.7mm) ===');
  let lineHits = 0;
  __dbg.labels.forEach((lb) => {
    const box = { l: lb.cx - lb.hw, r: lb.cx + lb.hw, t: lb.cy - lb.hh, b: lb.cy + lb.hh };
    let best = Infinity;
    let bestSeg = null;
    segRegistry.forEach((sg) => {
      if (sg.page !== lb.page) return;
      const d = segBoxDist(sg.x1, sg.y1, sg.x2, sg.y2, box);
      if (d < best) { best = d; bestSeg = sg; }
    });
    if (best < 0.7) {
      lineHits++;
      console.log('  LHIT', JSON.stringify({
        label: lb.label, page: lb.page, lx: +lb.cx.toFixed(2), ly: +lb.cy.toFixed(2), dist: +best.toFixed(2),
        seg: bestSeg ? { x1: +bestSeg.x1.toFixed(1), y1: +bestSeg.y1.toFixed(1), x2: +bestSeg.x2.toFixed(1), y2: +bestSeg.y2.toFixed(1) } : null,
      }));
    }
  });
  console.log('jumlah label menabrak garis:', lineHits);

  const labelKegiatan = __dbg.labels.filter((lb) => (lb.cx - lb.hw) < LIM + 0.2);
  console.log('=== LABEL MASUK KOLOM KEGIATAN (leftX < ' + (LIM + 0.2).toFixed(2) + ') ===');
  console.log('jumlah:', labelKegiatan.length);
  labelKegiatan.slice(0, 40).forEach((lb) => console.log('  LB', JSON.stringify({
    label: lb.label, page: lb.page, lx: +lb.cx.toFixed(2), ly: +lb.cy.toFixed(2), left: +(lb.cx - lb.hw).toFixed(2),
  })));
}
