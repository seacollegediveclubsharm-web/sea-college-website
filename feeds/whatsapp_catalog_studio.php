<?php
/**
 * Sea College Dive Club — WhatsApp Business Catalog Copy-Paste Studio & Numbered Photo ZIP Pack.
 *
 * STRICT OPERATIONAL SAFETY RULE (HUMAN OFFICE-PC / MOBILE APP ONLY):
 * NEVER open, link, or automate WhatsApp Web (`web.whatsapp.com`) in any cloud VM, remote server,
 * headless browser, or automated script. All automated WhatsApp integration runs exclusively via
 * Meta's Official WhatsApp Business Cloud API (`graph.facebook.com`) or 1-click `https://wa.me/` links.
 *
 * Routes:
 * - Interactive Side-by-Side Studio: https://seacollegediveclub.com/feeds/whatsapp-catalog-studio
 * - All 59 Numbered Photos ZIP:      https://seacollegediveclub.com/feeds/whatsapp-catalog-photos.zip
 * - Top Best-Sellers Photos ZIP:     https://seacollegediveclub.com/feeds/whatsapp-catalog-photos.zip?top=1
 *
 * Built specifically for Egyptian (+20) WhatsApp Business App numbers (`+20 10 33991525`) where Meta
 * disables Facebook Shop sync and forces numeric catalog price fields to `EGP`.
 */
declare(strict_types=1);

define('SC_NO_SESSION', true);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once ROOT_DIR . '/includes/catalog_helpers.php';

$catalog       = require ROOT_DIR . '/data/catalog.php';
$itemGalleries = is_file(ROOT_DIR . '/data/item_galleries.php') ? (require ROOT_DIR . '/data/item_galleries.php') : [];

// Priority ranking so #01–#18 are the highest-volume bookings on WhatsApp
$priorityOrder = [
    'snork-ras-adult'  => 1,
    'dsd-2-boat'       => 2,
    'dsd-quick-boat'   => 3,
    'dsd-quick-reef'   => 4,
    'owd'              => 5,
    'aowd'             => 6,
    'bundle-mega'      => 7,
    'bundle-stars'     => 8,
    'bundle-super'     => 9,
    'dive-2'           => 10,
    'dive-6'           => 11,
    'dive-10'          => 12,
    'sup-thistlegorm'  => 13,
    'private-1-5'      => 14,
    'private-6-10'     => 15,
    'speed-2h'         => 16,
    'nitrox'           => 17,
    'bubblemaker'      => 18,
];

$rawItems = [];
foreach ($catalog as $catKey => $cat) {
    foreach ($cat['groups'] as $group) {
        foreach ($group['items'] as $it) {
            if (!sc_is_catalog_item($it)) {
                continue;
            }
            $id = (string) $it['id'];
            $saleEur = (float) $it['price'];
            $saveEur = !empty($it['save']) && is_numeric($it['save']) ? (float) $it['save'] : 0.0;
            if (!empty($it['regular_price']) && is_numeric($it['regular_price']) && (float) $it['regular_price'] > $saleEur) {
                $baseEur = (float) $it['regular_price'];
                $saveEur = $baseEur - $saleEur;
            } else {
                $baseEur = $saveEur > 0 ? ($saleEur + $saveEur) : $saleEur;
            }

            $imgRel = !empty($it['img']) ? ('images/' . ltrim((string) $it['img'], '/')) : 'images/og-default.jpg';
            if (!is_file(ROOT_DIR . '/assets/' . $imgRel)) {
                $imgRel = 'images/og-default.jpg';
            }

            $bucket = match ((string) $catKey) {
                'padi-courses', 'offers' => 'courses',
                'snorkeling'             => 'boats',
                default                  => 'diving',
            };

            $dur = trim((string) ($it['duration'] ?? ''));
            $cleanDesc = trim((string) ($it['desc'] ?? ''));
            $priceLine = $saveEur > 0
                ? sprintf('Official Price: €%s (Save €%s off €%s) · €0 upfront online deposit — pay on arrival in EUR, USD, GBP or EGP at official bank rate.', number_format($saleEur, 0), number_format($saveEur, 0), number_format($baseEur, 0))
                : sprintf('Official Price: €%s · €0 upfront online deposit — pay on arrival in EUR, USD, GBP or EGP at official bank rate.', number_format($saleEur, 0));

            $waDesc = $priceLine
                . "\n" . $cleanDesc
                . ($dur !== '' ? " (Duration: {$dur})." : '')
                . "\n✓ Official PADI 5-Star Dive Resort in Sharm El Sheikh (4.9★ · 3,270+ Google Reviews). Free A/C Sharm hotel pickup on packages.";

            $link = SITE_URL . page_link(item_path($it), '', 'en') . '?utm_source=whatsapp&utm_medium=catalog&utm_campaign=lara_wa_catalog';

            $rawItems[] = [
                'id'        => $id,
                'cat_key'   => (string) $catKey,
                'bucket'    => $bucket,
                'name'      => (string) $it['name'],
                'sale_eur'  => $saleEur,
                'base_eur'  => $baseEur,
                'has_sale'  => $saveEur > 0,
                'duration'  => $dur,
                'popular'   => !empty($it['popular']) || isset($priorityOrder[$id]),
                'prio'      => $priorityOrder[$id] ?? (!empty($it['popular']) ? 30 : 100),
                'desc'      => $waDesc,
                'link'      => $link,
                'img_rel'   => $imgRel,
                'img_disk'  => ROOT_DIR . '/assets/' . $imgRel,
                'img_url'   => SITE_URL . '/assets/' . $imgRel,
            ];
        }
    }
}

usort($rawItems, static function (array $a, array $b): int {
    if ($a['prio'] !== $b['prio']) {
        return $a['prio'] <=> $b['prio'];
    }
    return strcmp($a['name'], $b['name']);
});

foreach ($rawItems as $idx => &$item) {
    $num = sprintf('%02d', $idx + 1);
    $item['num'] = $num;
    $ext = strtolower(pathinfo($item['img_disk'], PATHINFO_EXTENSION)) ?: 'jpg';
    $item['zip_filename'] = "{$num}_{$item['id']}.{$ext}";
}
unset($item);

@header_remove('X-Powered-By');
header('X-Robots-Tag: noindex, nofollow');

// Stream numbered ZIP archive of catalog photos
if (sc_get_str('download') === 'zip') {
    if (!class_exists('ZipArchive')) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'ZipArchive extension is not available.';
        exit;
    }
    $topOnly = (sc_get_str('top') === '1');
    $subset  = $topOnly ? array_values(array_filter($rawItems, static fn(array $x): bool => $x['popular'])) : $rawItems;

    $tmpZip = tempnam(sys_get_temp_dir(), 'sc_wa_zip_');
    $zip = new ZipArchive();
    if ($tmpZip === false || $zip->open($tmpZip, ZipArchive::OVERWRITE) !== true) {
        http_response_code(500);
        echo 'Failed to create temporary ZIP.';
        exit;
    }

    $manifestLines = [
        'Sea College Dive Club — WhatsApp Business Catalog Photo Pack (+20 10 33991525)',
        'Generated: ' . gmdate('Y-m-d H:i:s') . ' UTC',
        'Every photo filename matches the exact #01, #02, #03... card number in:',
        SITE_URL . '/feeds/whatsapp-catalog-studio',
        str_repeat('-', 72),
    ];

    foreach ($subset as $it) {
        if (is_file($it['img_disk'])) {
            $zip->addFile($it['img_disk'], $it['zip_filename']);
            $manifestLines[] = sprintf('%s  ->  %s (€%s)  |  %s', $it['zip_filename'], $it['name'], number_format((float) $it['sale_eur'], 0), $it['link']);
        }
    }
    $zip->addFromString('00_PHOTO_ORDER_INDEX.txt', implode("\n", $manifestLines) . "\n");
    $zip->close();

    $dlName = $topOnly ? 'Sea_College_WhatsApp_Top18_Photos.zip' : 'Sea_College_WhatsApp_All59_Photos.zip';
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $dlName . '"');
    header('Content-Length: ' . (string) filesize($tmpZip));
    readfile($tmpZip);
    @unlink($tmpZip);
    exit;
}

$defaultEgpRate = (int) (CURRENCY_RATES['EGP'] ?? 55);
if ($defaultEgpRate < 45) {
    $defaultEgpRate = 55;
}
$itemsJson = json_encode(array_map(static fn(array $x): array => [
    'num'          => $x['num'],
    'id'           => $x['id'],
    'bucket'       => $x['bucket'],
    'name'         => $x['name'],
    'sale_eur'     => $x['sale_eur'],
    'base_eur'     => $x['base_eur'],
    'has_sale'     => $x['has_sale'],
    'popular'      => $x['popular'],
    'desc'         => $x['desc'],
    'link'         => $x['link'],
    'img_url'      => $x['img_url'],
    'zip_filename' => $x['zip_filename'],
], $rawItems), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>WhatsApp Web Catalog 1-Click Studio (+20 10 33991525) — Sea College Dive Club</title>
  <style>
    :root {
      --bg: #041322; --card: #0b2239; --border: rgba(56,189,248,0.28);
      --text: #f1f5f9; --muted: #94a3b8; --cyan: #38bdf8; --emerald: #10b981; --amber: #f59e0b;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0; padding: 16px; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      background: var(--bg); color: var(--text); font-size: 13.5px; line-height: 1.45;
    }
    .wrap { max-width: 1040px; margin: 0 auto; }
    .hero {
      background: linear-gradient(135deg, rgba(16,185,129,0.18), rgba(14,165,233,0.14));
      border: 1px solid rgba(16,185,129,0.45); border-radius: 14px; padding: 16px; margin-bottom: 14px;
    }
    .hero h1 { margin: 0 0 6px; font-size: 19px; color: #6ee7b7; }
    .hero p { margin: 0; color: #cbd5e1; font-size: 13px; }
    .toolbar {
      display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between;
      background: var(--card); border: 1px solid var(--border); border-radius: 12px; padding: 12px; margin-bottom: 12px;
      position: sticky; top: 8px; z-index: 20; box-shadow: 0 8px 24px rgba(0,0,0,0.45);
    }
    .btn {
      display: inline-flex; align-items: center; gap: 5px; padding: 7px 12px; border-radius: 8px;
      border: 1px solid var(--border); background: rgba(4,19,34,0.85); color: var(--text);
      font-size: 12px; font-weight: 700; cursor: pointer; text-decoration: none; transition: 0.14s;
    }
    .btn:hover { border-color: var(--cyan); background: rgba(56,189,248,0.18); }
    .btn-emerald { background: rgba(16,185,129,0.22); border-color: #10b981; color: #a7f3d0; }
    .btn-emerald:hover { background: #10b981; color: #041322; }
    .btn-amber { background: rgba(245,158,11,0.2); border-color: #f59e0b; color: #fde68a; }
    .btn.active { background: var(--cyan); color: #041322; border-color: var(--cyan); }
    input[type="text"], input[type="number"] {
      background: #041322; border: 1px solid var(--border); color: #fff; border-radius: 7px;
      padding: 6px 9px; font-size: 12.5px; font-weight: 700;
    }
    .grid { display: grid; gap: 12px; }
    .item-card {
      background: var(--card); border: 1px solid var(--border); border-radius: 12px; padding: 12px;
      display: grid; grid-template-columns: 128px 1fr; gap: 12px; align-items: start;
    }
    .item-card.is-done { opacity: 0.58; border-color: rgba(16,185,129,0.65); background: rgba(6,78,59,0.22); }
    @media (max-width: 640px) { .item-card { grid-template-columns: 1fr; } }
    .thumb-box { display: flex; flex-direction: column; gap: 6px; }
    .thumb-box img { width: 100%; height: 96px; object-fit: cover; border-radius: 8px; border: 1px solid var(--border); }
    .field-row {
      display: grid; grid-template-columns: 130px 1fr auto; gap: 8px; align-items: center;
      padding: 5px 8px; background: rgba(4,19,34,0.6); border-radius: 7px; margin-bottom: 5px;
    }
    .field-lbl { font-size: 11px; font-weight: 800; color: #7dd3fc; }
    .field-val { font-size: 12px; color: #e2e8f0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .toast {
      position: fixed; bottom: 18px; right: 18px; background: #10b981; color: #041322;
      font-weight: 900; padding: 10px 16px; border-radius: 10px; display: none; z-index: 99;
      box-shadow: 0 8px 24px rgba(0,0,0,0.45);
    }
  </style>
</head>
<body>
  <div class="wrap">
    <div class="hero">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
        <div>
          <h1>🟢 WhatsApp Business Catalog Copy-Paste Studio — +20 10 33991525</h1>
          <p>Human manual copy-paste helper for your physical office desktop or WhatsApp Business mobile app. Download the numbered photo ZIP once, then click <b>Copy</b> on each field.</p>
          <div style="margin-top:10px;padding:10px 14px;background:rgba(220,38,38,0.18);border:1px solid #ef4444;border-radius:10px;color:#fecaca;font-size:12.5px;line-height:1.5;font-weight:700;">
            🚫 <u>STRICT ANTI-BAN SAFETY RULE (OFFICE PC / MOBILE APP ONLY)</u>: Use this manual helper ONLY on your physical office PC or mobile phone. <b>NEVER open, link, or automate WhatsApp Web (<code>web.whatsapp.com</code>) in any cloud VM, remote server, or automated/headless browser</b> — cloud browser linking triggers WhatsApp anti-automation cooldowns. All automated messaging runs exclusively via Meta's Official WhatsApp Business Cloud API (<code>graph.facebook.com</code>).
          </div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <a class="btn btn-emerald" href="/feeds/whatsapp-catalog-photos.zip?top=1">📦 Download Top 18 Best-Seller Photos (.ZIP)</a>
          <a class="btn btn-amber" href="/feeds/whatsapp-catalog-photos.zip">📦 Download All 59 Numbered Photos (.ZIP)</a>
        </div>
      </div>
    </div>

    <div class="toolbar">
      <div style="display:flex;gap:5px;flex-wrap:wrap;" id="filterTabs">
        <button type="button" class="btn active" onclick="setFilter('popular', this)">⭐ Top 18 Best-Sellers</button>
        <button type="button" class="btn" onclick="setFilter('boats', this)">🛥️ Snorkeling &amp; Yachts</button>
        <button type="button" class="btn" onclick="setFilter('diving', this)">🤿 Intro &amp; Dive Packages</button>
        <button type="button" class="btn" onclick="setFilter('courses', this)">🎓 PADI Courses &amp; Bundles</button>
        <button type="button" class="btn" onclick="setFilter('all', this)">📋 All 59 Items</button>
      </div>
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
        <input type="text" id="qInput" placeholder="Search trip or SKU..." oninput="renderCards()" style="width:165px;">
        <label style="display:inline-flex;align-items:center;gap:5px;font-size:12px;font-weight:700;cursor:pointer;">
          <input type="checkbox" id="eurInTitle" checked onchange="renderCards()"> Show (€) in Name
        </label>
        <label style="display:inline-flex;align-items:center;gap:5px;font-size:12px;font-weight:700;color:#fde68a;">
          1 EUR = <input type="number" id="egpRate" value="<?= (int) $defaultEgpRate ?>" min="1" step="0.5" style="width:66px;" oninput="renderCards()"> EGP
        </label>
        <span id="doneCounter" style="font-size:12px;font-weight:900;color:#6ee7b7;">0 / 59 Added</span>
      </div>
    </div>

    <div id="cardsGrid" class="grid"></div>
  </div>
  <div id="toast" class="toast"></div>

  <script>
    const ITEMS = <?= $itemsJson ?>;
    let activeFilter = 'popular';
    let doneMap = {};
    try { doneMap = JSON.parse(localStorage.getItem('sc_wa_cat_done_v1') || '{}') || {}; } catch (_) {}

    function esc(s) {
      return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function showToast(msg) {
      const t = document.getElementById('toast');
      t.textContent = msg;
      t.style.display = 'block';
      clearTimeout(window.__toastT);
      window.__toastT = setTimeout(() => { t.style.display = 'none'; }, 1600);
    }

    function copyText(val, label) {
      navigator.clipboard.writeText(val).then(() => showToast('✅ Copied ' + label));
    }

    function toggleDone(id) {
      doneMap[id] = !doneMap[id];
      try { localStorage.setItem('sc_wa_cat_done_v1', JSON.stringify(doneMap)); } catch (_) {}
      renderCards();
    }

    function setFilter(f, btn) {
      activeFilter = f;
      document.querySelectorAll('#filterTabs .btn').forEach((b) => b.classList.remove('active'));
      if (btn) btn.classList.add('active');
      renderCards();
    }

    function calcEgp(eur, rate) {
      return Math.round((Number(eur) * rate) / 10) * 10;
    }

    function renderCards() {
      const q = (document.getElementById('qInput').value || '').trim().toLowerCase();
      const showEur = document.getElementById('eurInTitle').checked;
      const rate = Math.max(1, Number(document.getElementById('egpRate').value || 55));

      const doneTotal = ITEMS.filter((x) => doneMap[x.id]).length;
      document.getElementById('doneCounter').textContent = `${doneTotal} / ${ITEMS.length} Added`;

      const list = ITEMS.filter((it) => {
        if (activeFilter === 'popular' && !it.popular) return false;
        if (['boats', 'diving', 'courses'].includes(activeFilter) && it.bucket !== activeFilter) return false;
        if (q && !(`${it.num} ${it.id} ${it.name} ${it.desc}`).toLowerCase().includes(q)) return false;
        return true;
      });

      document.getElementById('cardsGrid').innerHTML = list.map((it, idx) => {
        const isDone = Boolean(doneMap[it.id]);
        const titleStr = showEur ? `${it.name} (€${it.sale_eur})` : it.name;
        const baseEgp = calcEgp(it.base_eur, rate);
        const saleEgp = calcEgp(it.sale_eur, rate);
        const priceEgpToCopy = String(it.has_sale ? baseEgp : saleEgp);
        const saleEgpToCopy = it.has_sale ? String(saleEgp) : '';

        return `
          <div class="item-card ${isDone ? 'is-done' : ''}">
            <div class="thumb-box">
              <div style="display:flex;justify-content:space-between;align-items:center;">
                <span style="font-weight:900;color:var(--cyan);font-size:13px;">#${esc(it.num)}</span>
                <span style="font-weight:900;color:#fde68a;font-size:12.5px;">€${esc(it.sale_eur)}</span>
              </div>
              <img src="${esc(it.img_url)}" alt="${esc(it.name)}" loading="lazy">
              <a class="btn" style="justify-content:center;padding:5px 8px;font-size:11px;" href="${esc(it.img_url)}" download="${esc(it.zip_filename)}">⬇️ ${esc(it.zip_filename)}</a>
              <button type="button" class="btn ${isDone ? 'btn-emerald' : ''}" style="justify-content:center;padding:5px 8px;font-size:11px;" onclick="toggleDone('${esc(it.id)}')">
                ${isDone ? '✅ Added to WhatsApp' : '⬜ Mark Added'}
              </button>
            </div>
            <div>
              <div class="field-row">
                <span class="field-lbl">1. Name</span>
                <span class="field-val"><b>${esc(titleStr)}</b></span>
                <button type="button" class="btn btn-emerald" style="padding:4px 10px;" onclick='copyText(${JSON.stringify(titleStr)}, "Name")'>📋 Copy Name</button>
              </div>
              <div class="field-row">
                <span class="field-lbl">2. Price EGP (Opt.)</span>
                <span class="field-val">${esc(priceEgpToCopy)} EGP <span style="color:var(--muted);font-size:11px;">(or leave blank in WhatsApp to show € only)</span></span>
                <button type="button" class="btn" style="padding:4px 10px;" onclick='copyText(${JSON.stringify(priceEgpToCopy)}, "Price EGP")'>📋 Copy EGP</button>
              </div>
              ${it.has_sale ? `
                <div class="field-row">
                  <span class="field-lbl">3. Sale price EGP</span>
                  <span class="field-val" style="color:#6ee7b7;font-weight:800;">${esc(saleEgpToCopy)} EGP (€${esc(it.sale_eur)} instead of €${esc(it.base_eur)})</span>
                  <button type="button" class="btn btn-amber" style="padding:4px 10px;" onclick='copyText(${JSON.stringify(saleEgpToCopy)}, "Sale price EGP")'>📋 Copy Sale EGP</button>
                </div>
              ` : ''}
              <div class="field-row">
                <span class="field-lbl">4. Description</span>
                <span class="field-val">${esc(it.desc.replace(/\n/g, ' • '))}</span>
                <button type="button" class="btn btn-emerald" style="padding:4px 10px;" onclick='copyText(${JSON.stringify(it.desc)}, "Description")'>📋 Copy Desc</button>
              </div>
              <div class="field-row">
                <span class="field-lbl">5. Link</span>
                <span class="field-val" style="color:#93c5fd;">${esc(it.link)}</span>
                <button type="button" class="btn btn-emerald" style="padding:4px 10px;" onclick='copyText(${JSON.stringify(it.link)}, "Link")'>📋 Copy Link</button>
              </div>
            </div>
          </div>
        `;
      }).join('');
    }

    renderCards();
  </script>
</body>
</html>
