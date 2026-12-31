/**
 * Jovens Academy — Google Sheets Webhook & Auto-Styler (Google Apps Script)
 *
 * Setup (recommended — container-bound to your "jovens_music_production" Sheet):
 *   1. Open your "jovens_music_production" Google Sheet -> Extensions -> Apps Script.
 *   2. Replace Code.gs with this entire file and click Save (Ctrl+S).
 *   3. (Optional) If you created this script standalone at script.google.com instead of
 *      inside the Sheet, paste your Sheet ID into SPREADSHEET_ID below (or set GOOGLE_SHEET_ID in .env).
 *   4. (Optional) Run `styleAllTabs` once from the toolbar dropdown to format any existing tabs/rows.
 *   5. Click Deploy -> New deployment (or Manage deployments -> Edit -> Version: New version):
 *        - Type: Web app
 *        - Execute as: Me
 *        - Who has access: Anyone
 *   6. Copy the `/exec` URL into `.env` as `GOOGLE_SHEET_WEBHOOK_URL=...`.
 *
 * Tabs auto-created & professionally styled:
 *   - "Masterclass"
 *   - "Course Applications"
 */

const WEBHOOK_SECRET = '';   // Optional: match GOOGLE_SHEET_WEBHOOK_SECRET in .env
const SPREADSHEET_ID = '';   // Optional: only needed if script is standalone (not opened via Extensions -> Apps Script)
const FALLBACK_SHEET_NAME = 'jovens_music_production';

const STYLE = {
  headerBg: '#1F2937',
  headerFg: '#FFFFFF',
  headerAccentBorder: '#D4A853',
  rowEvenBg: '#FFFFFF',
  rowOddBg: '#F9FAFB',
  dataFg: '#111827',
  borderColor: '#E5E7EB',
  fontFamily: 'Arial',
  headerHeight: 36,
  rowHeight: 30,
  colPaddingPx: 26,
  minColWidthPx: 95,
  maxColWidthPx: 360
};

const TAB_CONFIG = {
  masterclass: {
    name: 'Masterclass',
    headers: [
      'ID',
      'Full Name',
      'Email',
      'Phone',
      'Country',
      'State',
      'City',
      'Pincode',
      'Specialization',
      'Selected Masterclass',
      'Timezone',
      'Created At (UTC)'
    ],
    // 1-based column indexes formatted as plain text '@' (prevents +phone #ERROR! or scientific notation)
    textCols: [1, 4, 8, 12],
    centerCols: [1]
  },
  course: {
    name: 'Course Applications',
    headers: [
      'ID',
      'Full Name',
      'Email',
      'Phone',
      'Date of Birth',
      'Country',
      'Specialization',
      'Course Opted For',
      'Message',
      'Created At (UTC)'
    ],
    textCols: [1, 4, 5, 10],
    centerCols: [1]
  }
};

function doGet() {
  const ss = resolveSpreadsheet({});
  return jsonResponse({
    ok: Boolean(ss),
    status: ss ? 'ready' : 'unbound',
    spreadsheet: ss ? ss.getName() : '',
    error: ss ? null : 'Open your Google Sheet -> Extensions -> Apps Script, or set SPREADSHEET_ID.'
  });
}

function doPost(e) {
  const lock = LockService.getScriptLock();
  try {
    lock.waitLock(10000);
  } catch (lockErr) {
    return jsonResponse({ ok: false, error: 'Sheet is busy, please retry.' });
  }

  try {
    if (!e || !e.postData || !e.postData.contents) {
      return jsonResponse({ ok: false, error: 'Empty POST body.' });
    }

    const payload = JSON.parse(e.postData.contents);

    if (WEBHOOK_SECRET !== '' && String(payload.secret || '') !== WEBHOOK_SECRET) {
      return jsonResponse({ ok: false, error: 'Invalid webhook secret.' });
    }

    const ss = resolveSpreadsheet(payload);
    if (!ss) {
      return jsonResponse({
        ok: false,
        error: 'Script must be bound to a Google Sheet (open jovens_music_production -> Extensions -> Apps Script, or set SPREADSHEET_ID in Code.gs).'
      });
    }

    if (payload.type === 'ping') {
      return jsonResponse({
        ok: true,
        status: 'connected',
        spreadsheet: ss.getName()
      });
    }

    const type = payload.type === 'course' ? 'course' : (payload.type === 'masterclass' ? 'masterclass' : '');
    if (!type) {
      return jsonResponse({ ok: false, error: 'Unknown submission type: ' + String(payload.type || '') });
    }

    const cfg = TAB_CONFIG[type];
    const sheet = getOrCreateSheet(ss, cfg);

    // Deduplicate by ID so admin retries never create duplicate rows.
    if (payload.id && hasExistingId(sheet, String(payload.id))) {
      return jsonResponse({ ok: true, status: 'success', tab: cfg.name, duplicate_skipped: true });
    }

    const row = type === 'masterclass'
      ? [
          String(payload.id || ''),
          String(payload.name || ''),
          String(payload.email || ''),
          String(payload.phone || ''),
          String(payload.country || ''),
          String(payload.state || ''),
          String(payload.city || ''),
          String(payload.pincode || ''),
          String(payload.specialization || ''),
          String(payload.selected_masterclass || payload.masterclass || ''),
          String(payload.timezone || ''),
          String(payload.created_at || new Date().toISOString())
        ]
      : [
          String(payload.id || ''),
          String(payload.name || ''),
          String(payload.email || ''),
          String(payload.phone || ''),
          String(payload.dob || ''),
          String(payload.country || ''),
          String(payload.specialization || ''),
          String(payload.course || payload.course_opted || ''),
          String(payload.message || ''),
          String(payload.created_at || new Date().toISOString())
        ];

    const nextRow = sheet.getLastRow() + 1;
    const rowRange = sheet.getRange(nextRow, 1, 1, cfg.headers.length);

    // Pre-format plain-text columns ('@') BEFORE writing values so '+91 ...' is never parsed as a formula
    // and long phone numbers / leading-zero pincodes never turn into scientific notation.
    for (let i = 0; i < cfg.textCols.length; i++) {
      sheet.getRange(nextRow, cfg.textCols[i]).setNumberFormat('@');
    }

    rowRange.setValues([row]);
    styleDataRow(sheet, cfg, nextRow);
    refreshFilterAndColumns(sheet, cfg);

    return jsonResponse({
      ok: true,
      status: 'success',
      spreadsheet: ss.getName(),
      tab: cfg.name,
      row: nextRow
    });
  } catch (err) {
    return jsonResponse({
      ok: false,
      error: err && err.message ? err.message : String(err)
    });
  } finally {
    lock.releaseLock();
  }
}

/**
 * Resolve target spreadsheet:
 *   1. Explicit SPREADSHEET_ID constant or payload.sheet_id
 *   2. Active container-bound spreadsheet (Extensions -> Apps Script)
 */
function resolveSpreadsheet(payload) {
  const explicitId = String(SPREADSHEET_ID || (payload && payload.sheet_id) || '').trim();
  if (explicitId !== '') {
    try {
      return SpreadsheetApp.openById(explicitId);
    } catch (e) {}
  }
  const active = SpreadsheetApp.getActiveSpreadsheet();
  if (active) {
    return active;
  }
  return null;
}

/**
 * Ensure tab exists with styled frozen header row, filter, and plain-text column formats.
 */
function getOrCreateSheet(ss, cfg) {
  let sheet = ss.getSheetByName(cfg.name);
  if (!sheet) {
    sheet = ss.insertSheet(cfg.name);
  }
  if (sheet.getLastRow() === 0) {
    const headerRange = sheet.getRange(1, 1, 1, cfg.headers.length);
    headerRange.setValues([cfg.headers]);
    styleHeaderRow(sheet, cfg);
    autoFitColumnsWithPadding(sheet, cfg.headers.length);
  }
  return sheet;
}

/**
 * Apply dark charcoal header styling (#1F2937), bold white text, frozen row 1, and gold bottom accent.
 */
function styleHeaderRow(sheet, cfg) {
  const numCols = cfg.headers.length;
  const headerRange = sheet.getRange(1, 1, 1, numCols);

  sheet.setFrozenRows(1);
  sheet.setRowHeight(1, STYLE.headerHeight);

  headerRange
    .setBackground(STYLE.headerBg)
    .setFontColor(STYLE.headerFg)
    .setFontFamily(STYLE.fontFamily)
    .setFontSize(10)
    .setFontWeight('bold')
    .setVerticalAlignment('middle')
    .setHorizontalAlignment('left')
    .setWrapStrategy(SpreadsheetApp.WrapStrategy.CLIP)
    .setBorder(true, true, true, true, true, false, '#374151', SpreadsheetApp.BorderStyle.SOLID)
    .setBorder(null, null, true, null, null, null, STYLE.headerAccentBorder, SpreadsheetApp.BorderStyle.SOLID_MEDIUM);

  for (let i = 0; i < cfg.centerCols.length; i++) {
    sheet.getRange(1, cfg.centerCols[i]).setHorizontalAlignment('center');
  }
}

/**
 * Style a single appended data row with zebra striping (#FFFFFF / #F9FAFB), borders (#E5E7EB), and alignment.
 */
function styleDataRow(sheet, cfg, rowIndex) {
  const numCols = cfg.headers.length;
  const bg = rowIndex % 2 === 0 ? STYLE.rowEvenBg : STYLE.rowOddBg;
  const rowRange = sheet.getRange(rowIndex, 1, 1, numCols);

  sheet.setRowHeight(rowIndex, STYLE.rowHeight);

  rowRange
    .setBackground(bg)
    .setFontColor(STYLE.dataFg)
    .setFontFamily(STYLE.fontFamily)
    .setFontSize(10)
    .setFontWeight('normal')
    .setVerticalAlignment('middle')
    .setHorizontalAlignment('left')
    .setWrapStrategy(SpreadsheetApp.WrapStrategy.CLIP)
    .setBorder(true, true, true, true, true, true, STYLE.borderColor, SpreadsheetApp.BorderStyle.SOLID);

  for (let i = 0; i < cfg.centerCols.length; i++) {
    sheet.getRange(rowIndex, cfg.centerCols[i]).setHorizontalAlignment('center');
  }
}

/**
 * Keep the header filter covering all rows and auto-fit columns with comfortable padding.
 */
function refreshFilterAndColumns(sheet, cfg) {
  const numCols = cfg.headers.length;
  const lastRow = Math.max(1, sheet.getLastRow());
  const existingFilter = sheet.getFilter();
  if (existingFilter) {
    existingFilter.remove();
  }
  sheet.getRange(1, 1, lastRow, numCols).createFilter();
  autoFitColumnsWithPadding(sheet, numCols);
}

/**
 * Auto-resize columns to fit content, then add breathing-room padding clamped to [min, max].
 */
function autoFitColumnsWithPadding(sheet, numCols) {
  sheet.autoResizeColumns(1, numCols);
  for (let col = 1; col <= numCols; col++) {
    const current = sheet.getColumnWidth(col);
    const padded = Math.min(STYLE.maxColWidthPx, Math.max(STYLE.minColWidthPx, current + STYLE.colPaddingPx));
    sheet.setColumnWidth(col, padded);
  }
}

/**
 * Run this function manually once from the Apps Script editor toolbar (`styleAllTabs` -> Run)
 * to apply full styling, zebra striping, plain-text phone formats, filters, and column padding
 * to already-created "Masterclass" and "Course Applications" tabs.
 */
function styleAllTabs() {
  const ss = resolveSpreadsheet({});
  if (!ss) {
    throw new Error('No spreadsheet found. Open your Sheet -> Extensions -> Apps Script, or set SPREADSHEET_ID.');
  }

  Object.keys(TAB_CONFIG).forEach(function (key) {
    const cfg = TAB_CONFIG[key];
    const sheet = getOrCreateSheet(ss, cfg);
    const lastRow = sheet.getLastRow();
    const numCols = cfg.headers.length;

    // Ensure header labels and styling are up to date
    sheet.getRange(1, 1, 1, numCols).setValues([cfg.headers]);
    styleHeaderRow(sheet, cfg);

    if (lastRow >= 2) {
      const dataRows = lastRow - 1;
      for (let i = 0; i < cfg.textCols.length; i++) {
        sheet.getRange(2, cfg.textCols[i], dataRows, 1).setNumberFormat('@');
      }
      const fullDataRange = sheet.getRange(2, 1, dataRows, numCols);
      fullDataRange
        .setFontColor(STYLE.dataFg)
        .setFontFamily(STYLE.fontFamily)
        .setFontSize(10)
        .setFontWeight('normal')
        .setVerticalAlignment('middle')
        .setHorizontalAlignment('left')
        .setWrapStrategy(SpreadsheetApp.WrapStrategy.CLIP)
        .setBorder(true, true, true, true, true, true, STYLE.borderColor, SpreadsheetApp.BorderStyle.SOLID);

      // Apply zebra striping across all existing rows in one batch
      const bgs = [];
      for (let r = 2; r <= lastRow; r++) {
        const color = r % 2 === 0 ? STYLE.rowEvenBg : STYLE.rowOddBg;
        const rowColors = [];
        for (let c = 0; c < numCols; c++) {
          rowColors.push(color);
        }
        bgs.push(rowColors);
        sheet.setRowHeight(r, STYLE.rowHeight);
      }
      fullDataRange.setBackgrounds(bgs);

      for (let i = 0; i < cfg.centerCols.length; i++) {
        sheet.getRange(2, cfg.centerCols[i], dataRows, 1).setHorizontalAlignment('center');
      }
    }

    refreshFilterAndColumns(sheet, cfg);
  });
}

function hasExistingId(sheet, targetId) {
  const lastRow = sheet.getLastRow();
  if (lastRow <= 1) {
    return false;
  }
  const ids = sheet.getRange(2, 1, lastRow - 1, 1).getValues();
  for (let i = 0; i < ids.length; i++) {
    if (String(ids[i][0]) === targetId) {
      return true;
    }
  }
  return false;
}

function jsonResponse(obj) {
  return ContentService
    .createTextOutput(JSON.stringify(obj))
    .setMimeType(ContentService.MimeType.JSON);
}
