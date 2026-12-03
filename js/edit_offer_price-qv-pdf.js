/**
 * ใบเสนอราคา PDF — หน้า edit_offer_price (อ้างอิงหัวเอกสารเดียวกับใบประเมิน)
 */
(function (global) {
  'use strict';

  var B = global.mnEop || {};
  var D = global.mnDocPrint;
  if (!D || !B.trpId) { return; }

  var doc = global.document;
  var DOC_LABELS = B.docLabels || {};

  function normDocKey(s) { return String(s == null ? '' : s).replace(/\s+/g, ' ').trim(); }

  function docLabel(key) {
    var k = normDocKey(key);
    var row = DOC_LABELS[k] || DOC_LABELS[key];
    if (row) {
      if (row.qv && String(row.qv).trim()) { return String(row.qv).trim(); }
      if (row.assess && String(row.assess).trim()) { return String(row.assess).trim(); }
    }
    return k;
  }

  function fieldVal(id) {
    var el = doc.getElementById(id);
    return el ? String(el.value || '').trim() : '';
  }

  function repairLines() {
    return B.repairLines || [];
  }

  function qvHtml() {
    var esc = D.esc;
    var pdfDate = D.pdfDate;
    var CO = D.PDF_CO;
    var qvNo = fieldVal('trp_qv_number') || B.qvNumber || '—';
    var qvDate = pdfDate(fieldVal('trp_qv_date') || B.qvDate || '');
    var qvSend = fieldVal('trp_qv_send') || B.qvSend || '—';
    var price = fieldVal('trp_qv_price') || B.qvPrice || '—';
    var lines = repairLines();
    var now = new Date();
    var pad = function (n) { return (n < 10 ? '0' : '') + n; };
    var printed = pad(now.getDate()) + '/' + pad(now.getMonth() + 1) + '/' + now.getFullYear() + ' ' + pad(now.getHours()) + ':' + pad(now.getMinutes());

    var css = ''
      + '@page{size:A4;margin:14mm 13mm 16mm}'
      + '*{box-sizing:border-box}html,body{margin:0;padding:0}'
      + 'body{font-family:"Sarabun","Noto Sans Thai",Tahoma,sans-serif;font-size:10.5pt;line-height:1.5;color:#1e293b;-webkit-print-color-adjust:exact;print-color-adjust:exact}'
      + '.lh{display:flex;justify-content:space-between;align-items:center;gap:16px;padding-bottom:9px}'
      + '.co{display:flex;align-items:center;gap:12px;min-width:0}'
      + '.co img{height:19mm;width:auto}'
      + '.co .nm{font-size:12.5pt;font-weight:700;color:#0f172a}'
      + '.co .ne{font-size:10.5pt;font-weight:600;color:#0f4c81}'
      + '.co .ad{font-size:8.5pt;color:#475569;line-height:1.45;margin-top:2px}'
      + '.dt{text-align:right}.dt h1{margin:0;font-size:18pt;font-weight:700;color:#0f4c81}'
      + '.dt .en{font-size:8.5pt;color:#64748b;letter-spacing:.14em;text-transform:uppercase;margin-top:2px}'
      + '.rule{height:2.5pt;background:#0f4c81}'
      + '.meta{display:flex;margin-top:9px;border:1px solid #cbd5e1;border-radius:6px;font-size:9.5pt;overflow:hidden}'
      + '.meta div{flex:1;padding:4px 12px;border-left:1px solid #e2e8f0}'
      + '.meta div:first-child{border-left:0}'
      + '.meta span{color:#64748b;font-size:8.5pt;display:block}'
      + '.meta b{font-weight:600;color:#0f172a}'
      + 'h2{margin:14px 0 6px;font-size:11.5pt;font-weight:700;color:#0f4c81}'
      + 'table{width:100%;border-collapse:collapse}'
      + '.info td{padding:4px 8px;border:1px solid #e2e8f0;vertical-align:top}'
      + '.info td.k{width:22%;background:#f8fafc;color:#475569;font-weight:500}'
      + '.qv-parts th{background:#0f4c81;color:#fff;font-size:9.5pt;text-align:left;padding:5px 8px}'
      + '.qv-parts td{padding:5px 8px;border-bottom:1px solid #e2e8f0;vertical-align:top}'
      + '.qv-parts td.n{width:8%;text-align:center;color:#64748b}'
      + '.qv-parts .bundle-sub{margin:4px 0 0;padding-left:14px;font-size:9.5pt;color:#475569;line-height:1.45}'
      + '.qv-parts .bundle-sub li{margin:2px 0}'
      + '.qv-parts .bundle-tag{display:inline-block;font-size:9pt;color:#6d28d9;background:#f2ecfd;padding:0 5px;border-radius:4px;margin-left:6px}'
      + '.total{margin-top:12px;border:1px solid #cbd5e1;border-radius:6px;padding:8px 12px;display:flex;justify-content:space-between;align-items:baseline}'
      + '.total b{font-size:13pt;color:#0f4c81}'
      + '.note{margin-top:10px;font-size:9pt;color:#475569;line-height:1.55}'
      + '.ft{margin-top:22px;display:flex;justify-content:space-between;font-size:8pt;color:#94a3b8;border-top:1px solid #e2e8f0;padding-top:3px}'
      + '@media screen{html{background:#cbd5e1}body{width:210mm;min-height:297mm;margin:20px auto;padding:14mm 13mm;background:#fff;box-shadow:0 6px 28px rgba(15,23,42,.2)}#sheet{outline:none}}';

    var html = '<!DOCTYPE html><html lang="th"><head><meta charset="utf-8"><title>ใบเสนอราคา</title>'
      + '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap">'
      + '<style>' + css + '</style></head><body><div id="sheet" contenteditable="true" spellcheck="false">';

    html += '<div class="lh"><div class="co"><img src="' + esc(new URL('_img/bitcombine-logo.png', location.href).href) + '" alt="">'
      + '<div><div class="nm">' + esc(CO.th) + '</div><div class="ne">' + esc(CO.en) + '</div>'
      + '<div class="ad">' + esc(CO.addr) + '<br>' + CO.contact.map(esc).join(' &nbsp; ') + '<br>' + esc(CO.web) + '</div></div></div>'
      + '<div class="dt"><h1>ใบเสนอราคา</h1><div class="en">Quotation</div></div></div><div class="rule"></div>';

    html += '<div class="meta">'
      + '<div><span>เลขที่ QV</span><b>' + esc(qvNo) + '</b></div>'
      + '<div><span>วันที่เสนอราคา</span><b>' + esc(qvDate || '—') + '</b></div>'
      + '<div><span>เลขที่ใบงาน</span><b>' + esc(B.jobNo || '—') + '</b></div>'
      + '<div><span>ส่งโดย</span><b>' + esc(qvSend) + '</b></div></div>';

    html += '<section><h2>ข้อมูลลูกค้า / ผู้ติดต่อ</h2><table class="info">'
      + '<tr><td class="k">บริษัท</td><td colspan="3">' + esc(B.company || '—') + '</td></tr>'
      + '<tr><td class="k">ผู้ติดต่อ</td><td>' + esc(B.contactName || '—') + '</td><td class="k">โทรศัพท์</td><td>' + esc(B.contactTel || '—') + '</td></tr>'
      + '<tr><td class="k">ที่อยู่</td><td colspan="3">' + esc(B.address || '—') + '</td></tr>'
      + '</table></section>';

    html += '<section><h2>รายละเอียดเครื่อง</h2><table class="info">'
      + '<tr><td class="k">รุ่น</td><td>' + esc(B.product || '—') + '</td><td class="k">หมายเลขเครื่อง</td><td>' + esc(B.sn || '—') + '</td></tr>'
      + '</table></section>';

    html += '<section><h2>รายการซ่อมที่เสนอ</h2>';
    if (lines.length) {
      html += '<table class="qv-parts"><thead><tr><th class="n">ลำดับ</th><th>รายการ</th></tr></thead><tbody>'
        + lines.map(function (row, i) {
          var cell = esc(row.label || docLabel(row.key));
          if (row.type === 'bundle' && row.members && row.members.length) {
            cell += '<span class="bundle-tag">ชุด</span>'
              + '<ul class="bundle-sub">' + row.members.map(function (m) {
                return '<li>• ' + esc(m.label || docLabel(m.key)) + '</li>';
              }).join('') + '</ul>';
          }
          return '<tr><td class="n">' + (i + 1) + '</td><td>' + cell + '</td></tr>';
        }).join('') + '</tbody></table>';
    } else {
      html += '<p>— ไม่มีรายการซ่อม —</p>';
    }
    html += '<div class="total"><span>ราคารวม VAT</span><b>' + esc(price) + (price !== '—' ? ' บาท' : '') + '</b></div>'
      + '<p class="note">ราคานี้รวมภาษีมูลค่าเพิ่มแล้ว | ใบเสนอราคามีอายุ 30 วันนับจากวันที่เสนอราคา (เว้นแต่จะตกลงเป็นอย่างอื่น)</p>'
      + '</section>';

    html += '<div class="ft"><span>' + esc((B.product || '') + (B.sn ? '  S/N ' + B.sn : '')) + '</span>'
      + '<span>พิมพ์เมื่อ <span class="pt">' + printed + '</span></span></div>';
    html += '</div><button type="button" id="x" style="display:none">&times;</button></body></html>';
    return html;
  }

  function pdfName() {
    var sn = B.sn || B.product || 'เครื่อง';
    var d = fieldVal('trp_qv_date') || B.qvDate || '';
    return ('ใบเสนอราคา_' + sn + '_' + d).replace(/[\\/:*?"<>|\s]+/g, '_');
  }

  var viewer = D.createViewer({
    title: 'ตัวอย่างใบเสนอราคา',
    subtitle: 'คลิกแก้ข้อความได้ก่อนบันทึกเป็น PDF — ไม่เปลี่ยนข้อมูล QV ในหน้าฟอร์ม',
    endpoint: 'qv_pdf',
    trpId: B.trpId,
    canStore: true,
    storedEdit: B.qvPdfEdit || null,
    buildHtml: qvHtml,
    fileName: pdfName,
    bodyClass: 'mn-eop-qv-pdf-open',
    delSelector: '.qv-parts tbody tr,.info tr,.total,.note',
    onClose: function () {
      if (B.qvPdfOnly && B.returnUrl) {
        global.location.href = B.returnUrl;
      }
    }
  });

  function openQvPdf() {
    viewer.open();
  }

  global.mnEditOfferPriceOpenQvPdf = openQvPdf;

  doc.addEventListener('DOMContentLoaded', function () {
    var btn = doc.getElementById('mn_eop_qv_pdf');
    if (btn) { btn.addEventListener('click', function (e) { e.preventDefault(); openQvPdf(); }); }
    if (B.qvPdfOnly) {
      var back = doc.getElementById('mn_eop_qv_pdf_back');
      if (back && B.returnUrl) {
        back.setAttribute('href', B.returnUrl);
      }
      setTimeout(openQvPdf, 120);
    }
    ['trp_qv_date', 'trp_qv_number', 'trp_qv_price', 'trp_qv_send'].forEach(function (id) {
      var el = doc.getElementById(id);
      if (el) {
        el.addEventListener('change', function () { viewer.setStored(null); });
      }
    });
  });
}(typeof window !== 'undefined' ? window : this));