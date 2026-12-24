<?php
/**
 * 2027 Express Booking & Instant Confirmation Flow (`check-in.php` & `thank-you.php`).
 * Variables consumed if set before include:
 *   $checkin_event_id   = string (optional lead_event_id from thank-you.php or ?ref=)
 *   $checkin_standalone = bool   (true on check-in.php, false on thank-you.php)
 *   $checkin_prefill    = array  (optional Step-1 reservation prefill from thank-you.php)
 */
declare(strict_types=1);

$checkin_event_id   = (string) ($checkin_event_id ?? '');
$checkin_standalone = !empty($checkin_standalone);
$checkin_prefill    = is_array($checkin_prefill ?? null) ? $checkin_prefill : [];
$ciToday            = date('Y-m-d');
$ciShareUrl         = SITE_URL . page_link('/check-in');

$pfName     = trim((string) ($checkin_prefill['name'] ?? sc_get_str('name')));
$pfPhone    = trim((string) ($checkin_prefill['phone'] ?? sc_get_str('phone')));
$pfDate     = trim((string) ($checkin_prefill['date'] ?? sc_get_str('date')));
$pfHotel    = trim((string) ($checkin_prefill['hotel'] ?? sc_get_str('hotel')));
$pfInterest = trim((string) ($checkin_prefill['interest'] ?? sc_get_str('trip')));
$pfPeople   = max(1, min(12, (int) ($checkin_prefill['people'] ?? (sc_get_str('pax') !== '' ? (int) sc_get_str('pax') : 1))));
$pfLevel    = strtolower(trim((string) ($checkin_prefill['level'] ?? '')));
$isBeginnerDefault = ($pfLevel === 'none');
$hasPrefill = ($pfName !== '' || $pfPhone !== '' || $pfInterest !== '');

$hzData = require ROOT_DIR . '/data/hotel_zones.php';
$ciZonesLookup = [];
foreach (($hzData['zones'] ?? []) as $zk => $zv) {
    $ciZonesLookup[$zk] = [
        'label'  => loc($zv['label'] ?? $zk),
        'pickup' => (string) ($zv['pickup'] ?? '07:30–07:50'),
    ];
}
$ciHotelsLookup = [];
foreach (($hzData['hotels'] ?? []) as $hv) {
    $zCode = (string) ($hv['zone'] ?? 'montazah');
    $ciHotelsLookup[] = [
        'n' => (string) ($hv['name'] ?? ''),
        'k' => (string) ($hv['kw'] ?? ''),
        'z' => $ciZonesLookup[$zCode]['label'] ?? $zCode,
        'p' => $ciZonesLookup[$zCode]['pickup'] ?? '07:30–07:50',
    ];
}
$ciHotelsJson = e((string) json_encode($ciHotelsLookup, JSON_UNESCAPED_UNICODE));
?>
<form class="lead-form checkin-form checkin-2027 card" id="diver-checkin-form" action="/handlers/diver_checkin.php" method="post" enctype="multipart/form-data" data-ajax-form data-checkin-form data-event="diver_checkin" data-hotel-lookup="<?= $ciHotelsJson ?>" novalidate>
  <?= csrf_field() ?>
  <?= attribution_fields() ?>
  <input type="hidden" name="lead_event_id" value="<?= e($checkin_event_id) ?>">
  <input type="hidden" name="lang" value="<?= e(LANG) ?>">
  <input type="hidden" name="pickup_window" value="" data-ci-pickup-input>
  <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

  <div class="checkin-form__head">
    <div>
      <span class="ci27-badge"><?= te('ci_express_badge') ?></span>
      <h2><?= te($checkin_standalone ? 'checkin_page_title' : 'checkin_title') ?></h2>
      <p><?= te($checkin_standalone ? 'checkin_page_sub' : 'checkin_sub') ?></p>
    </div>
    <div class="checkin-share">
      <small><?= te('checkin_share_note') ?></small>
      <button type="button" class="btn btn--ghost btn--sm" data-copy-checkin="<?= e($ciShareUrl) ?>">🔗 <span><?= te('checkin_copy_link') ?></span></button>
    </div>
  </div>

  <!-- Sticky 3-Step Jump Pills with Live Completion Status -->
  <nav class="ci27-steps" aria-label="Booking confirmation steps">
    <a href="#ci-card-1" class="ci27-step is-active" data-ci-step-pill="1">
      <span class="ci27-step__dot" data-ci-step-dot="1"><?= $hasPrefill ? '✓' : '1' ?></span>
      <span><?= te('ci_step1_pill') ?></span>
    </a>
    <a href="#ci-card-2" class="ci27-step" data-ci-step-pill="2">
      <span class="ci27-step__dot" data-ci-step-dot="2">2</span>
      <span><?= te('ci_step2_pill') ?></span>
    </a>
    <a href="#ci-card-3" class="ci27-step" data-ci-step-pill="3">
      <span class="ci27-step__dot" data-ci-step-dot="3">3</span>
      <span><?= te('ci_step3_pill') ?></span>
    </a>
  </nav>

  <?php if ($hasPrefill): ?>
    <p class="alert alert--ok ci27-prefill-note" role="status"><?= te('ci_prefilled_badge') ?></p>
  <?php endif; ?>

  <!-- ================= CARD 1: GUEST & RESERVATION BASICS ================= -->
  <section class="ci27-card" id="ci-card-1">
    <header class="ci27-card__head">
      <span class="ci27-num">1</span>
      <h3><?= te('ci_step1_pill') ?></h3>
    </header>
    <div class="form-grid">
      <div class="field">
        <label for="ci-name"><?= te('form_name') ?> *</label>
        <input id="ci-name" name="name" required minlength="2" maxlength="100" autocomplete="name" value="<?= e($pfName) ?>">
      </div>
      <div class="field">
        <label for="ci-phone"><?= te('form_phone') ?> *</label>
        <input id="ci-phone" name="phone" type="tel" data-phone-code-picker required pattern="\+?[0-9 ()\-]{6,24}" maxlength="30" autocomplete="tel" dir="ltr" placeholder="+44 7700 900000" value="<?= e($pfPhone) ?>">
      </div>
      <div class="field">
        <label for="ci-trip"><?= te('ci_trip_label') ?></label>
        <input id="ci-trip" name="booking_summary" maxlength="200" placeholder="<?= te('ci_trip_ph') ?>" value="<?= e($pfInterest) ?>">
      </div>
      <div class="field field--sm">
        <label for="ci-arrival"><?= te('checkin_arrival_date') ?></label>
        <input id="ci-arrival" name="arrival_date" type="date" min="<?= e($ciToday) ?>" value="<?= e($pfDate) ?>">
      </div>
      <div class="field field--sm">
        <label for="ci-divers"><?= te('checkin_divers_count') ?></label>
        <select id="ci-divers" name="divers_count">
          <?php for ($d = 1; $d <= 10; $d++): ?>
            <option value="<?= $d ?>"<?= $d === $pfPeople ? ' selected' : '' ?>><?= $d ?></option>
          <?php endfor; ?>
        </select>
      </div>
    </div>
  </section>

  <!-- ================= CARD 2: CAMERA / ATTACHMENT IDs & DIVE HISTORY ================= -->
  <section class="ci27-card" id="ci-card-2">
    <header class="ci27-card__head">
      <span class="ci27-num">2</span>
      <h3><?= te('ci_step2_pill') ?></h3>
    </header>

    <!-- 2A. Passport Camera / Attachment -->
    <div class="ci27-docbox" data-doc-box="passport">
      <div class="ci27-docbox__info">
        <strong>🛂 <?= te('ci_passport_title') ?></strong>
        <p><?= te('ci_passport_sub') ?></p>
      </div>
      <div class="ci27-docbox__btns">
        <button type="button" class="btn btn--primary btn--sm ci27-cam-btn" data-open-cam="passport">
          📷 <span><?= te('ci_open_camera') ?></span>
        </button>
        <label class="btn btn--ghost btn--sm ci27-file-btn">
          📎 <span><?= te('ci_attach_file') ?></span>
          <input type="file" accept="image/*,application/pdf" data-attach-input="passport" hidden>
        </label>
        <input type="file" accept="image/*" capture="environment" data-cam-input="passport" hidden>
        <input type="file" name="passport_file" accept="image/*,application/pdf" data-doc-canonical="passport" hidden>
      </div>
      <div class="ci27-doc-preview" data-doc-preview="passport" hidden></div>
      <label class="ci27-inline-toggle">
        <input type="checkbox" name="passport_later" value="1" data-passport-later>
        <span><?= te('ci_passport_later') ?></span>
      </label>
    </div>

    <!-- 2B. Diving License Camera / Attachment + Beginner Smart Toggle -->
    <div class="ci27-docbox" data-doc-box="license">
      <div class="ci27-docbox__top">
        <div class="ci27-docbox__info">
          <strong>🪪 <?= te('ci_license_title') ?></strong>
          <p><?= te('ci_license_sub') ?></p>
        </div>
        <label class="ci27-pill-toggle">
          <input type="checkbox" name="is_beginner" value="1" data-beginner-toggle<?= $isBeginnerDefault ? ' checked' : '' ?>>
          <span>🌟 <?= te('ci_beginner_toggle') ?></span>
        </label>
      </div>

      <div class="ci27-cert-panel" data-cert-panel<?= $isBeginnerDefault ? ' hidden' : '' ?>>
        <div class="ci27-docbox__btns">
          <button type="button" class="btn btn--primary btn--sm ci27-cam-btn" data-open-cam="license">
            📷 <span><?= te('ci_open_camera') ?></span>
          </button>
          <label class="btn btn--ghost btn--sm ci27-file-btn">
            📎 <span><?= te('ci_attach_file') ?></span>
            <input type="file" accept="image/*,application/pdf" data-attach-input="license" hidden>
          </label>
          <input type="file" accept="image/*" capture="environment" data-cam-input="license" hidden>
          <input type="file" name="license_file" accept="image/*,application/pdf" data-doc-canonical="license" hidden>
        </div>
        <div class="ci27-doc-preview" data-doc-preview="license" hidden></div>

        <div class="form-grid ci27-subgrid">
          <div class="field">
            <label for="ci-agency"><?= te('checkin_agency') ?></label>
            <div class="ci27-chips" data-select-chips="ci-agency">
              <?php foreach (['PADI', 'SSI', 'CMAS', 'BSAC', 'NAUI', 'SDI', 'NDL', 'SNSI', 'NAD', 'Other'] as $ag): ?>
                <button type="button" class="ci27-chip<?= (!$isBeginnerDefault && $ag === 'PADI') ? ' is-active' : '' ?>" data-chip-val="<?= e($ag) ?>"><?= e($ag === 'Other' ? t('checkin_other') : $ag) ?></button>
              <?php endforeach; ?>
            </div>
            <select id="ci-agency" name="cert_agency" class="ci27-sr-select">
              <option value="None / Beginner"<?= $isBeginnerDefault ? ' selected' : '' ?>><?= te('checkin_none') ?></option>
              <option value="PADI"<?= !$isBeginnerDefault ? ' selected' : '' ?>>PADI</option>
              <option value="SSI">SSI</option>
              <option value="CMAS">CMAS</option>
              <option value="BSAC">BSAC</option>
              <option value="NAUI">NAUI</option>
              <option value="SDI">SDI</option>
              <option value="NDL">NDL</option>
              <option value="SNSI">SNSI</option>
              <option value="NAD">NAD</option>
              <option value="Other"><?= te('checkin_other') ?></option>
            </select>
          </div>
          <div class="field">
            <label for="ci-cert"><?= te('checkin_cert') ?></label>
            <input id="ci-cert" name="cert_number" maxlength="50" dir="ltr" placeholder="Optional if card photo attached">
          </div>

          <!-- 2C. How Many Dives You Had -->
          <div class="field">
            <label for="ci-logged">📊 <?= te('ci_dives_quick') ?></label>
            <div class="ci27-chips" data-dives-chips>
              <button type="button" class="ci27-chip" data-dives-val="5">1–10</button>
              <button type="button" class="ci27-chip" data-dives-val="20">11–30</button>
              <button type="button" class="ci27-chip" data-dives-val="40">31–50</button>
              <button type="button" class="ci27-chip" data-dives-val="75">50–100</button>
              <button type="button" class="ci27-chip" data-dives-val="120">100+</button>
            </div>
            <input id="ci-logged" name="logged_dives" type="number" min="0" max="9999" placeholder="e.g. 25" dir="ltr" inputmode="numeric">
          </div>

          <!-- 2D. Last Dive Date -->
          <div class="field">
            <label for="ci-last-dive">📆 <?= te('ci_lastdive_quick') ?></label>
            <div class="ci27-chips" data-lastdive-chips>
              <button type="button" class="ci27-chip" data-days-ago="15"><?= te('ci_chip_30d') ?></button>
              <button type="button" class="ci27-chip" data-days-ago="90"><?= te('ci_chip_3m') ?></button>
              <button type="button" class="ci27-chip" data-days-ago="165"><?= te('ci_chip_6m') ?></button>
              <button type="button" class="ci27-chip" data-days-ago="400"><?= te('ci_chip_1y') ?></button>
            </div>
            <input id="ci-last-dive" name="last_dive_date" type="date" max="<?= e($ciToday) ?>" data-last-dive-input>
          </div>

          <div class="field field--full" data-last-dive-wrap hidden>
            <p class="alert checkin-hint" data-last-dive-hint role="status" aria-live="polite"></p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- ================= CARD 3: SMART EQUIPMENT SIZING, HOTEL & ROOM # ================= -->
  <section class="ci27-card" id="ci-card-3">
    <header class="ci27-card__head">
      <span class="ci27-num">3</span>
      <h3><?= te('ci_step3_pill') ?></h3>
    </header>

    <!-- 3A. Equipment Sizes + 1-Tap Height/Weight Auto-Fit -->
    <div class="ci27-gearbox">
      <div class="ci27-docbox__top">
        <strong>🤿 <?= te('ci_gear_title') ?></strong>
        <label class="ci27-pill-toggle">
          <input type="checkbox" name="own_gear" value="1" data-own-gear-toggle>
          <span>🎒 <?= te('ci_own_gear') ?></span>
        </label>
      </div>

      <div class="ci27-gear-panel" data-gear-panel>
        <p class="ci27-hint-sm"><?= te('ci_autofit_hint') ?></p>
        <div class="form-grid ci27-autofit-row">
          <div class="field field--sm">
            <label for="ci-height"><?= te('checkin_height') ?></label>
            <input id="ci-height" name="height_cm" type="number" min="100" max="225" placeholder="175" dir="ltr" inputmode="numeric" data-autofit-h>
          </div>
          <div class="field field--sm">
            <label for="ci-weight"><?= te('checkin_weight') ?></label>
            <input id="ci-weight" name="weight_kg" type="number" min="25" max="180" placeholder="72" dir="ltr" inputmode="numeric" data-autofit-w>
          </div>
        </div>

        <div class="ci27-size-rows">
          <div class="field">
            <label for="ci-suit"><?= te('checkin_wetsuit') ?></label>
            <div class="ci27-chips" data-select-chips="ci-suit">
              <button type="button" class="ci27-chip" data-chip-val="Child"><?= te('checkin_child') ?></button>
              <?php foreach (['XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL'] as $sz): ?>
                <button type="button" class="ci27-chip" data-chip-val="<?= e($sz) ?>"><?= e($sz) ?></button>
              <?php endforeach; ?>
            </div>
            <select id="ci-suit" name="wetsuit_size" class="ci27-sr-select">
              <option value="">—</option>
              <option value="Child"><?= te('checkin_child') ?></option>
              <?php foreach (['XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL'] as $sz): ?>
                <option value="<?= e($sz) ?>"><?= e($sz) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-grid">
            <div class="field">
              <label for="ci-suit-style"><?= te('ci_suit_style_lbl') ?></label>
              <div class="ci27-chips" data-select-chips="ci-suit-style">
                <button type="button" class="ci27-chip" data-chip-val="Short"><?= te('ci_suit_short') ?></button>
                <button type="button" class="ci27-chip" data-chip-val="Long"><?= te('ci_suit_long') ?></button>
              </div>
              <select id="ci-suit-style" name="wetsuit_style" class="ci27-sr-select">
                <option value="">—</option>
                <option value="Short"><?= te('ci_suit_short') ?></option>
                <option value="Long"><?= te('ci_suit_long') ?></option>
              </select>
            </div>

            <div class="field">
              <label for="ci-suit-mm"><?= te('ci_suit_mm_lbl') ?></label>
              <div class="ci27-chips" data-select-chips="ci-suit-mm">
                <button type="button" class="ci27-chip" data-chip-val="3mm">3mm</button>
                <button type="button" class="ci27-chip" data-chip-val="5mm">5mm</button>
              </div>
              <select id="ci-suit-mm" name="wetsuit_thickness" class="ci27-sr-select">
                <option value="">—</option>
                <option value="3mm">3mm</option>
                <option value="5mm">5mm</option>
              </select>
            </div>
          </div>

          <div class="field">
            <label for="ci-bcd"><?= te('checkin_bcd') ?></label>
            <div class="ci27-chips" data-select-chips="ci-bcd">
              <button type="button" class="ci27-chip" data-chip-val="Child"><?= te('checkin_child') ?></button>
              <?php foreach (['XS', 'S', 'M', 'L', 'XL', 'XXL'] as $sz): ?>
                <button type="button" class="ci27-chip" data-chip-val="<?= e($sz) ?>"><?= e($sz) ?></button>
              <?php endforeach; ?>
            </div>
            <select id="ci-bcd" name="bcd_size" class="ci27-sr-select">
              <option value="">—</option>
              <option value="Child"><?= te('checkin_child') ?></option>
              <?php foreach (['XS', 'S', 'M', 'L', 'XL', 'XXL'] as $sz): ?>
                <option value="<?= e($sz) ?>"><?= e($sz) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <label for="ci-fin"><?= te('checkin_fin') ?></label>
            <div class="ci27-chips" data-select-chips="ci-fin">
              <?php foreach (['35-36', '37-38', '39-40', '41-42', '43-44', '45-46', '47'] as $sz): ?>
                <button type="button" class="ci27-chip" data-chip-val="<?= e($sz) ?>">EU <?= e($sz) ?></button>
              <?php endforeach; ?>
            </div>
            <select id="ci-fin" name="fin_size" class="ci27-sr-select">
              <option value="">—</option>
              <?php foreach (['35-36', '37-38', '39-40', '41-42', '42-43', '43-44', '45-46', '47'] as $sz): ?>
                <option value="<?= e($sz) ?>">EU <?= e($sz) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <label for="ci-fin-type"><?= te('ci_fin_type_lbl') ?></label>
            <div class="ci27-chips" data-select-chips="ci-fin-type">
              <button type="button" class="ci27-chip" data-chip-val="Open Heel"><?= te('ci_fin_open') ?></button>
              <button type="button" class="ci27-chip" data-chip-val="Closed Heel"><?= te('ci_fin_closed') ?></button>
            </div>
            <select id="ci-fin-type" name="fin_type" class="ci27-sr-select">
              <option value="">—</option>
              <option value="Open Heel"><?= te('ci_fin_open') ?></option>
              <option value="Closed Heel"><?= te('ci_fin_closed') ?></option>
            </select>
          </div>
        </div>
      </div>

      <div class="ci27-size-rows" style="margin-top:.75rem">
        <div class="field">
          <label for="ci-computer">⌚ <?= te('ci_computer_lbl') ?></label>
          <div class="ci27-chips" data-select-chips="ci-computer">
            <button type="button" class="ci27-chip" data-chip-val="Yes"><?= te('ci_computer_yes') ?></button>
            <button type="button" class="ci27-chip" data-chip-val="Own"><?= te('ci_computer_own') ?></button>
            <button type="button" class="ci27-chip" data-chip-val="No"><?= te('ci_computer_no') ?></button>
          </div>
          <select id="ci-computer" name="dive_computer" class="ci27-sr-select">
            <option value="">—</option>
            <option value="Yes"><?= te('ci_computer_yes') ?></option>
            <option value="Own"><?= te('ci_computer_own') ?></option>
            <option value="No"><?= te('ci_computer_no') ?></option>
          </select>
        </div>

        <div class="field">
          <label for="ci-tank">🧪 <?= te('ci_tank_lbl') ?></label>
          <div class="ci27-chips" data-select-chips="ci-tank">
            <button type="button" class="ci27-chip" data-chip-val="8L"><?= te('ci_tank_8l') ?></button>
            <button type="button" class="ci27-chip" data-chip-val="10L"><?= te('ci_tank_10l') ?></button>
            <button type="button" class="ci27-chip" data-chip-val="12L"><?= te('ci_tank_12l') ?></button>
            <button type="button" class="ci27-chip" data-chip-val="15L (Extra charge)"><?= te('ci_tank_15l') ?></button>
            <button type="button" class="ci27-chip" data-chip-val="Sidemount tanks (Extra charge)"><?= te('ci_tank_sidemount') ?></button>
          </div>
          <select id="ci-tank" name="tank_size" class="ci27-sr-select">
            <option value="">—</option>
            <option value="8L"><?= te('ci_tank_8l') ?></option>
            <option value="10L"><?= te('ci_tank_10l') ?></option>
            <option value="12L"><?= te('ci_tank_12l') ?></option>
            <option value="15L (Extra charge)"><?= te('ci_tank_15l') ?></option>
            <option value="Sidemount tanks (Extra charge)"><?= te('ci_tank_sidemount') ?></option>
          </select>
        </div>

        <div class="field field--full field--check" style="margin-top:.25rem">
          <label><input type="checkbox" name="nitrox_request" value="1"> <span>🫧 <?= te('checkin_nitrox') ?></span></label>
        </div>
      </div>
    </div>

    <!-- 3B. Hotel (Instant Sharm Zone & Pickup Auto-Detect) + Room Number -->
    <div class="ci27-hotelbox">
      <strong>🏨 <?= te('ci_hotel_title') ?></strong>
      <div class="form-grid" style="margin-top:.6rem">
        <div class="field">
          <label for="ci-hotel"><?= te('form_hotel') ?></label>
          <input id="ci-hotel" name="hotel" list="ci-sharm-hotels-list" maxlength="120" autocomplete="off" placeholder="<?= te('hc_placeholder') ?>" value="<?= e($pfHotel) ?>" data-ci-hotel-input>
          <datalist id="ci-sharm-hotels-list">
            <?php foreach (($hzData['hotels'] ?? []) as $hv): $zCode = (string) ($hv['zone'] ?? 'montazah'); ?>
              <option value="<?= e((string) $hv['name']) ?>"><?= e(($ciZonesLookup[$zCode]['label'] ?? '') . ' · ' . ($ciZonesLookup[$zCode]['pickup'] ?? '')) ?></option>
            <?php endforeach; ?>
          </datalist>
          <p class="ci27-pickup-pill" data-ci-pickup-badge hidden role="status" aria-live="polite"></p>
        </div>

        <div class="field field--sm">
          <label for="ci-room"><?= te('ci_room_req') ?></label>
          <input id="ci-room" name="room_number" maxlength="24" dir="ltr" placeholder="e.g. 412" data-ci-room-input>
          <label class="ci27-inline-toggle" style="margin-top:.4rem">
            <input type="checkbox" name="room_pending" value="1" data-room-later>
            <span><?= te('ci_room_later') ?></span>
          </label>
        </div>

        <div class="field field--full">
          <label for="ci-notes"><?= te('checkin_gear_notes') ?></label>
          <textarea id="ci-notes" name="gear_notes" rows="2" maxlength="1000" placeholder="<?= te('checkin_gear_notes_ph') ?>"></textarea>
        </div>
      </div>
    </div>

    <!-- 3C. Quick PADI Medical Pre-Check & Waiver -->
    <fieldset class="field field--full med-box" data-med-check>
      <legend class="med-box__title">🩺 <?= te('checkin_med_title') ?></legend>
      <p class="med-box__intro"><?= te('checkin_med_intro') ?></p>
      <?php for ($mq = 1; $mq <= 3; $mq++): ?>
        <div class="med-box__row">
          <label for="ci-med-<?= $mq ?>" dir="auto"><?= te("checkin_med_q{$mq}") ?></label>
          <select id="ci-med-<?= $mq ?>" name="med_q<?= $mq ?>" data-med-select>
            <option value="no"><?= te('checkin_no') ?></option>
            <option value="yes"><?= te('checkin_yes') ?></option>
          </select>
        </div>
      <?php endfor; ?>
      <p class="med-box__status alert alert--ok" data-med-alert role="status" aria-live="polite"><?= te('checkin_med_all_no') ?></p>
    </fieldset>

    <div class="field field--full field--check" style="margin-top:.75rem">
      <label><input type="checkbox" name="medical_waiver" value="1" required checked> <span><?= te('checkin_waiver') ?> *</span></label>
    </div>
  </section>

  <div class="form-actions ci27-actions">
    <button class="btn btn--wa btn--lg ci27-confirm-btn" type="submit" data-ci-submit-main>
      <?php include ROOT_DIR . '/assets/images/icon-whatsapp.svg'; ?>
      <span><?= te('ci_confirm_sayed_btn') ?></span>
    </button>
    <button class="btn btn--ghost" type="button" data-checkin-wa data-placement="<?= $checkin_standalone ? 'checkin_portal' : 'thankyou_checkin' ?>">
      <span><?= te('checkin_wa_btn') ?></span>
    </button>
  </div>
  <p class="form-status" role="status" aria-live="polite"></p>

  <!-- Instant Post-Submit Confirmed Booking Card + 1-Tap Lara WhatsApp Launch -->
  <div class="ci27-confirmed" data-ci-confirmed-box hidden role="region" aria-live="polite">
    <h3 class="ci27-confirmed__title" data-ci-confirmed-title><?= te('ci_confirmed_title') ?></h3>
    <pre class="ci27-confirmed__summary allow-select" data-ci-confirmed-summary dir="auto"></pre>
    <div class="ci27-confirmed__actions">
      <a class="btn btn--wa btn--lg" href="#" target="_blank" rel="noopener" data-ci-sayed-link>
        <?php include ROOT_DIR . '/assets/images/icon-whatsapp.svg'; ?>
        <span><?= te('ci_open_sayed_wa') ?></span>
      </a>
      <?php if (function_exists('sc_is_dual_stage') && sc_is_dual_stage()): ?>
      <a class="btn btn--ghost" href="#" target="_blank" rel="noopener" data-ci-sayed-backup-link hidden>
        <span>💬 <?= te('ci_also_sayed_wa') ?></span>
      </a>
      <?php endif; ?>
    </div>
    <p style="margin:.6rem 0 0;font-size:.82rem;color:var(--muted)">✉️ <?= te('lara_res_email_lbl') ?>: <bdi dir="ltr"><?= e(defined('LARA_RESERVATION_EMAIL') ? LARA_RESERVATION_EMAIL : 'info@seacollegediveclub.com') ?></bdi></p>
  </div>

  <!-- Desktop / WebRTC Live Camera Capture Modal (Fallback when not using mobile native capture="environment") -->
  <div class="ci27-cam-modal" data-ci-cam-modal hidden role="dialog" aria-modal="true" aria-label="<?= te('ci_cam_modal_title') ?>">
    <div class="ci27-cam-modal__box">
      <div class="ci27-cam-modal__head">
        <strong>📷 <?= te('ci_cam_modal_title') ?></strong>
        <button type="button" class="btn btn--ghost btn--sm" data-ci-cam-close>✕ <?= te('ci_cam_cancel') ?></button>
      </div>
      <video class="ci27-cam-modal__video" data-ci-cam-video autoplay playsinline muted></video>
      <div class="ci27-cam-modal__foot">
        <button type="button" class="btn btn--primary" data-ci-cam-snap>📸 <?= te('ci_cam_capture') ?></button>
      </div>
    </div>
  </div>
</form>
