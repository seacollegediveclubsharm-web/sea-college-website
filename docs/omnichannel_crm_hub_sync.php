<?php
/**
 * Sea College Dive Club — Unified Omnichannel ERP v3.7 CRM ↔ Marketing & Sales Operations Hub Sync (CLI Only).
 *
 * Inspects live SQLite Omnichannel CRM metrics (`website_leads_crm`, `omnichannel_crm_threads`,
 * `omnichannel_crm_messages`, `omnichannel_crm_events`, `ai_agent_api_audit`) and synchronizes
 * safe status/KPI summary cells in Google Sheet `15vrkKvIO9dGbIKOOvHy2MtSf7uKViyvSq8PWb4EINMY`
 * while strictly protecting:
 *   - `01_Executive_KPI_Hub` formulas (`C4:C8`, `E4:E7`, `B13:F13`, `B18:F20`) and `F12`
 *   - `06_Sales_CRM_WhatsApp_SOP!B2:B7` canonical stage tokens (`New..Paid`)
 *   - `10_WhatsApp_Sales_Queue` (`docs/marketing_hub_automation.gs` exclusive tab)
 *
 * Usage:
 *   php docs/omnichannel_crm_hub_sync.php --dry-run --json
 *   php docs/omnichannel_crm_hub_sync.php --execute --sheet-id=15vrkKvIO9dGbIKOOvHy2MtSf7uKViyvSq8PWb4EINMY
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: CLI only.\n");
}

define('SC_NO_SESSION', true);
require_once dirname(__DIR__) . '/config/site_config.php';
require_once dirname(__DIR__) . '/includes/erp_db.php';
require_once dirname(__DIR__) . '/includes/omnichannel_crm.php';

$argvList = $argv ?? [];
$execute  = in_array('--execute', $argvList, true);
$dryRun   = !$execute || in_array('--dry-run', $argvList, true);
if (in_array('--dry-run', $argvList, true)) {
    $execute = false;
}
$jsonOut  = in_array('--json', $argvList, true);
$sheetId  = '15vrkKvIO9dGbIKOOvHy2MtSf7uKViyvSq8PWb4EINMY';

foreach ($argvList as $arg) {
    if (str_starts_with($arg, '--sheet-id=')) {
        $cand = trim(substr($arg, strlen('--sheet-id=')));
        if ($cand !== '') {
            $sheetId = $cand;
        }
    }
}

$protectedRanges = [
    '01_Executive_KPI_Hub!C4:C8',
    '01_Executive_KPI_Hub!E4:E7',
    '01_Executive_KPI_Hub!B13:F13',
    '01_Executive_KPI_Hub!B18:F20',
    '01_Executive_KPI_Hub!F12',
    '06_Sales_CRM_WhatsApp_SOP!B2:B7',
    '10_WhatsApp_Sales_Queue',
];

/**
 * Guard against accidental writes to protected formula or automation ranges.
 */
function sc_hub_sync_assert_range_safe(string $targetA1): void
{
    $norm = strtoupper(trim($targetA1));
    if (str_starts_with($norm, '10_WHATSAPP_SALES_QUEUE')) {
        throw new RuntimeException('Protected tab violation: 10_WhatsApp_Sales_Queue cannot be modified by hub sync');
    }
    if (str_starts_with($norm, '06_SALES_CRM_WHATSAPP_SOP!B')) {
        throw new RuntimeException('Protected range violation: 06_Sales_CRM_WhatsApp_SOP!B2:B7 stage tokens are immutable');
    }
    if (str_starts_with($norm, '01_EXECUTIVE_KPI_HUB!')) {
        $cellPart = substr($norm, strlen('01_EXECUTIVE_KPI_HUB!'));
        if (preg_match('/^([A-Z]+)(\d+)/', $cellPart, $m)) {
            $row = (int) $m[2];
            if ($row <= 22) {
                throw new RuntimeException('Protected KPI formula block violation on 01_Executive_KPI_Hub row ' . $row);
            }
        }
    }
}

$pdo = sc_erp_pdo();
if (!$pdo) {
    $err = ['ok' => false, 'error' => 'Unable to open SQLite ERP database at ' . SC_ERP_DB_PATH];
    if ($jsonOut) {
        echo json_encode($err, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    } else {
        fwrite(STDERR, "ERROR: {$err['error']}\n");
    }
    exit(1);
}

sc_crm_ensure_schema($pdo);
$summary = sc_crm_summary_metrics($pdo);
$attr    = sc_crm_attribution_report($pdo);
$oct     = sc_crm_export_oct($pdo, ['include_all_paid' => true]);

$apiHandlerFile = ROOT_DIR . '/handlers/omnichannel_crm_api.php';
$engineFile     = ROOT_DIR . '/includes/omnichannel_crm.php';
$erpAppFile     = ROOT_DIR . '/erp-app.php';
$nowUtc         = gmdate('Y-m-d\TH:i:s\Z');

$liveNote = sprintf(
    'LIVE v3.7 Synced (%s) — Leads: %d (New: %d, Confirmed: %d, Paid: %d = €%s) | Threads: %d (%d msgs) | OCT Ready: %d | /api/omnichannel-crm (8 roles)',
    $nowUtc,
    (int) $summary['total_leads'],
    (int) $summary['new_leads'],
    (int) $summary['confirmed_vouchers'],
    (int) $summary['paid_leads'],
    number_format((float) $summary['total_paid_eur'], 2, '.', ''),
    (int) $summary['threads_total'],
    (int) $summary['messages_total'],
    (int) $oct['paid_count']
);

// Planned RAW cell updates strictly outside all protected formula/automation blocks
$plannedUpdates = [
    [
        'range'  => '06_Sales_CRM_WhatsApp_SOP!G1:H1',
        'values' => [['Live ERP v3.7 Omnichannel Sync Telemetry', $liveNote]],
    ],
];

foreach ($plannedUpdates as $u) {
    sc_hub_sync_assert_range_safe($u['range']);
}

$execResult = [
    'executed'    => false,
    'value_input' => 'RAW',
    'status'      => 'DRY_RUN_ONLY',
];

if ($execute) {
    $storageDir = defined('LEADS_STORAGE_DIR') ? LEADS_STORAGE_DIR : (ROOT_DIR . '/storage');
    if (!is_dir($storageDir)) {
        @mkdir($storageDir, 0750, true);
    }
    $batchFile = $storageDir . '/.crm_hub_sync_batch_' . bin2hex(random_bytes(4)) . '.json';
    $batchSpec = [
        'value_input' => 'RAW',
        'data'        => $plannedUpdates,
    ];
    try {
        file_put_contents($batchFile, json_encode($batchSpec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $cmd = sprintf(
            'gsheets mutate batch %s --file %s 2>&1',
            escapeshellarg($sheetId),
            escapeshellarg($batchFile)
        );
        $outLines = [];
        $exitCode = 0;
        exec($cmd, $outLines, $exitCode);
        $rawOut = trim(implode("\n", $outLines));
        if ($exitCode !== 0) {
            throw new RuntimeException('gsheets mutate batch failed (exit ' . $exitCode . '): ' . $rawOut);
        }
        sc_crm_log_event($pdo, [
            'created_at' => $nowUtc,
            'event_type' => 'HUB_SYNC',
            'actor'      => 'CLI_HUB_SYNC',
            'actor_role' => 'hossam',
            'amount_eur' => (float) $summary['total_paid_eur'],
            'details'    => ['sheet_id' => $sheetId, 'updated_ranges' => array_column($plannedUpdates, 'range')],
        ]);
        $execResult = [
            'executed'    => true,
            'value_input' => 'RAW',
            'status'      => 'SYNCED_OK',
            'cli_output'  => $rawOut,
        ];
    } finally {
        if (is_file($batchFile)) {
            @unlink($batchFile);
        }
    }
}

$report = [
    'ok'               => true,
    'mode'             => $execute ? 'execute' : 'dry-run',
    'timestamp_utc'    => $nowUtc,
    'sheet_id'         => $sheetId,
    'sqlite_db_path'   => SC_ERP_DB_PATH,
    'components_ready' => [
        'omnichannel_engine' => is_file($engineFile),
        'rest_api_gateway'   => is_file($apiHandlerFile),
        'erp_app_pwa'        => is_file($erpAppFile),
        'supported_roles'    => SC_CRM_AGENT_ROLES,
        'canonical_stages'   => SC_CRM_STAGES,
    ],
    'protected_ranges_verified_untouched' => $protectedRanges,
    'crm_summary'      => $summary,
    'attribution'      => [
        'click_id_totals' => $attr['click_id_totals'],
        'by_channel'      => $attr['by_channel'],
    ],
    'oct_export_ready' => [
        'paid_leads_count'    => $oct['paid_count'],
        'google_ads_oct_rows' => count($oct['google_ads_oct']),
        'meta_capi_rows'      => count($oct['meta_capi_rows']),
    ],
    'planned_updates'  => $plannedUpdates,
    'sync_result'      => $execResult,
];

if ($jsonOut) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

echo "=== Sea College Unified Omnichannel CRM v3.7 -> Marketing Hub Sync ===\n";
echo "Mode          : " . strtoupper($report['mode']) . "\n";
echo "Target Sheet  : {$sheetId}\n";
echo "SQLite DB     : " . SC_ERP_DB_PATH . "\n";
echo "Leads Summary : {$summary['total_leads']} total | New={$summary['new_leads']} | Confirmed={$summary['confirmed_vouchers']} | Paid={$summary['paid_leads']} (€" . number_format((float) $summary['total_paid_eur'], 2) . ")\n";
echo "Inbox Threads : {$summary['threads_total']} threads | {$summary['messages_total']} messages | {$summary['events_total']} events\n";
echo "Sync Status   : {$execResult['status']}\n";
