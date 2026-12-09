<?php
declare(strict_types=1);
/* Invoice generator: schema, numbering, totals, revisions and the printable document.
 * Required by invoices.php, invoice-edit.php and invoice-view.php (after _admin.php). */

const INVOICE_TYPES = [
    'invoice'   => 'Invoice',
    'proforma'  => 'Proforma invoice',
    'quotation' => 'Quotation',
    'receipt'   => 'Receipt',
];

const INVOICE_STATUSES = [
    'draft'   => 'Draft',
    'sent'    => 'Sent',
    'partial' => 'Part paid',
    'paid'    => 'Paid',
    'void'    => 'Void',
];

/* code => [label, symbol, decimals] */
const CURRENCIES = [
    'KES' => ['Kenyan shilling', 'KSh', 2],
    'USD' => ['US dollar', '$', 2],
    'EUR' => ['Euro', '€', 2],
    'GBP' => ['British pound', '£', 2],
    'UGX' => ['Ugandan shilling', 'USh', 0],
    'TZS' => ['Tanzanian shilling', 'TSh', 2],
    'RWF' => ['Rwandan franc', 'FRw', 0],
    'ETB' => ['Ethiopian birr', 'Br', 2],
    'NGN' => ['Nigerian naira', '₦', 2],
    'GHS' => ['Ghanaian cedi', 'GH₵', 2],
    'ZAR' => ['South African rand', 'R', 2],
    'AED' => ['UAE dirham', 'AED', 2],
    'CNY' => ['Chinese yuan', '¥', 2],
    'INR' => ['Indian rupee', '₹', 2],
    'CAD' => ['Canadian dollar', 'C$', 2],
    'AUD' => ['Australian dollar', 'A$', 2],
];

/* Fields compared between versions, with the label used in the change log. */
const INVOICE_TRACKED = [
    'number' => 'Number', 'doc_type' => 'Document type', 'status' => 'Status', 'currency' => 'Currency',
    'headline' => 'Headline', 'summary' => 'Details', 'reference' => 'Reference',
    'issue_date' => 'Issue date', 'due_date' => 'Due date',
    'client_name' => 'Client name', 'client_company' => 'Client company', 'client_email' => 'Client email',
    'client_phone' => 'Client phone', 'client_address' => 'Client address', 'client_tax_id' => 'Client tax PIN',
    'discount_type' => 'Discount type', 'discount_value' => 'Discount', 'tax_label' => 'Tax label', 'tax_rate' => 'Tax rate',
    'amount_paid' => 'Amount paid', 'notes' => 'Notes', 'payment_info' => 'Payment details', 'terms' => 'Terms',
];

/** Create the invoice tables on first use, so no manual migration is needed. */
function ensure_invoice_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo->query('SELECT 1 FROM invoice_revisions LIMIT 1');
        return;
    } catch (Throwable $e) {
        // tables missing: fall through and create them
    }
    $sql = (string)file_get_contents(ROOT . '/data/migrations/2026-12-09-invoices.sql');
    $sql = preg_replace('/^--.*$/m', '', $sql);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        $pdo->exec($stmt);
    }
}

/* ---------- Money ---------- */

function cur_decimals(string $code): int
{
    return CURRENCIES[$code][2] ?? 2;
}

function money($amount, string $code, bool $withCode = true): string
{
    $s = number_format((float)$amount, cur_decimals($code), '.', ',');
    return $withCode ? $code . ' ' . $s : $s;
}

function qty_fmt($q): string
{
    $s = rtrim(rtrim(number_format((float)$q, 3, '.', ','), '0'), '.');
    return $s === '' || $s === '-0' ? '0' : $s;
}

/**
 * Recompute line amounts and totals on the server (never trust the browser's maths).
 * Returns [items, totals].
 */
function invoice_compute(array $items, string $discountType, float $discountValue, float $taxRate, string $currency): array
{
    $dp = cur_decimals($currency);
    $subtotal = 0.0;
    foreach ($items as &$it) {
        if ($it['kind'] === 'section') {
            $it['qty'] = 0; $it['rate'] = 0; $it['amount'] = 0;
            continue;
        }
        $it['amount'] = round((float)$it['qty'] * (float)$it['rate'], $dp);
        $subtotal += $it['amount'];
    }
    unset($it);
    $subtotal = round($subtotal, $dp);
    $discount = match ($discountType) {
        'percent' => round($subtotal * min(max($discountValue, 0), 100) / 100, $dp),
        'amount'  => round(min(max($discountValue, 0), $subtotal), $dp),
        default   => 0.0,
    };
    $taxable = $subtotal - $discount;
    $tax = round($taxable * max($taxRate, 0) / 100, $dp);
    return [$items, [
        'subtotal'       => $subtotal,
        'discount_total' => $discount,
        'tax_total'      => $tax,
        'total'          => round($taxable + $tax, $dp),
    ]];
}

/* ---------- Numbering ---------- */

function next_invoice_number(PDO $pdo, string $docType = 'invoice'): string
{
    $prefix = trim(S('invoice_prefix')) ?: 'NL';
    $typeCode = ['invoice' => '', 'proforma' => 'PF-', 'quotation' => 'Q-', 'receipt' => 'R-'][$docType] ?? '';
    $base = $prefix . '-' . $typeCode . date('Y') . '-';
    $st = $pdo->prepare('SELECT number FROM invoices WHERE number LIKE ?');
    $st->execute([str_replace(['%', '_'], ['\%', '\_'], $base) . '%']);
    $max = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $n) {
        if (preg_match('/(\d+)$/', $n, $m)) $max = max($max, (int)$m[1]);
    }
    return $base . str_pad((string)($max + 1), 4, '0', STR_PAD_LEFT);
}

/* ---------- Loading & snapshots ---------- */

function invoice_load(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT * FROM invoices WHERE id = ?');
    $st->execute([$id]);
    $inv = $st->fetch();
    if (!$inv) return null;
    $st = $pdo->prepare('SELECT kind, description, details, unit, qty, rate, amount FROM invoice_items WHERE invoice_id = ? ORDER BY sort_order, id');
    $st->execute([$id]);
    $inv['items'] = $st->fetchAll();
    return $inv;
}

/** Replace an invoice's BOQ rows. Items must already be computed (see invoice_compute). */
function save_invoice_items(PDO $pdo, int $invoiceId, array $items): void
{
    $pdo->prepare('DELETE FROM invoice_items WHERE invoice_id = ?')->execute([$invoiceId]);
    $st = $pdo->prepare('INSERT INTO invoice_items (invoice_id, sort_order, kind, description, details, unit, qty, rate, amount) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach (array_values($items) as $i => $it) {
        $st->execute([$invoiceId, $i, $it['kind'], $it['description'], (string)$it['details'], $it['unit'], $it['qty'], $it['rate'], $it['amount']]);
    }
}

/** The snapshot of the last recorded version (keeps the issuer details as they were then). */
function latest_snapshot(PDO $pdo, array $inv): array
{
    $st = $pdo->prepare('SELECT snapshot FROM invoice_revisions WHERE invoice_id = ? ORDER BY version DESC LIMIT 1');
    $st->execute([(int)$inv['id']]);
    $json = $st->fetchColumn();
    $snap = $json ? json_decode((string)$json, true) : null;
    return is_array($snap) ? $snap : invoice_snapshot($inv);
}

/** The issuer block (your company) frozen into every version, so old versions print exactly as issued. */
function invoice_issuer(): array
{
    return [
        'name'     => S('invoice_company') ?: S('site_name'),
        'address'  => S('invoice_address') ?: S('location'),
        'email'    => S('email'),
        'phone'    => S('phone_display') ?: S('phone'),
        'website'  => S('invoice_website'),
        'tax_id'   => S('invoice_tax_pin'),
        'footer'   => S('invoice_footer'),
    ];
}

function invoice_snapshot(array $inv): array
{
    $doc = [];
    foreach (array_merge(array_keys(INVOICE_TRACKED), ['id', 'subtotal', 'discount_total', 'tax_total', 'total', 'version', 'updated_by', 'updated_at', 'created_at']) as $k) {
        $doc[$k] = $inv[$k] ?? null;
    }
    $doc['items'] = array_map(fn($it) => [
        'kind' => $it['kind'], 'description' => $it['description'], 'details' => (string)$it['details'],
        'unit' => $it['unit'], 'qty' => (float)$it['qty'], 'rate' => (float)$it['rate'], 'amount' => (float)$it['amount'],
    ], $inv['items'] ?? []);
    $doc['issuer'] = $inv['issuer'] ?? invoice_issuer();
    return $doc;
}

/** Human-readable list of what changed between two snapshots. */
function invoice_diff(?array $old, array $new): array
{
    if (!$old) return ['Invoice created'];
    $out = [];
    $num = ['discount_value', 'tax_rate', 'amount_paid'];
    foreach (INVOICE_TRACKED as $k => $label) {
        $a = $old[$k] ?? ''; $b = $new[$k] ?? '';
        if (in_array($k, $num, true) ? (float)$a === (float)$b : trim((string)$a) === trim((string)$b)) continue;
        if (in_array($k, ['summary', 'client_address', 'notes', 'payment_info', 'terms'], true)) {
            $out[] = $label . ' edited';
        } elseif (in_array($k, $num, true)) {
            $out[] = $label . ': ' . qty_fmt($a ?: 0) . ' → ' . qty_fmt($b ?: 0);
        } elseif ($k === 'status') {
            $out[] = 'Status: ' . (INVOICE_STATUSES[$a] ?? $a) . ' → ' . (INVOICE_STATUSES[$b] ?? $b);
        } else {
            $out[] = $label . ': ' . ($a === '' || $a === null ? '(empty)' : $a) . ' → ' . ($b === '' || $b === null ? '(empty)' : $b);
        }
    }
    $ia = $old['items'] ?? []; $ib = $new['items'] ?? [];
    if (json_encode($ia) !== json_encode($ib)) {
        $ca = count(array_filter($ia, fn($i) => $i['kind'] === 'item'));
        $cb = count(array_filter($ib, fn($i) => $i['kind'] === 'item'));
        $out[] = 'Bill of quantities changed' . ($ca !== $cb ? " ($ca → $cb line items)" : '');
    }
    if ((float)($old['total'] ?? 0) !== (float)$new['total']) {
        $cur = (string)$new['currency'];
        $out[] = 'Total: ' . money($old['total'] ?? 0, (string)($old['currency'] ?? $cur)) . ' → ' . money($new['total'], $cur);
    }
    if (json_encode($old['issuer'] ?? null) !== json_encode($new['issuer'] ?? null)) {
        $out[] = 'Company details updated from Settings';
    }
    return $out;
}

/**
 * Record a version: JSON snapshot in the DB plus a self-contained HTML copy on disk
 * (data/invoices/<number>/v<version>.html). Call inside the save transaction.
 */
function invoice_record_revision(PDO $pdo, array $inv, string $action, array $summary, string $note = ''): void
{
    $snap = invoice_snapshot($inv);
    $file = invoice_store_file($snap);
    $pdo->prepare('INSERT INTO invoice_revisions (invoice_id, version, action, summary, note, snapshot, file, total, changed_by, ip)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([
            (int)$inv['id'], (int)$inv['version'], $action, implode("\n", $summary), mb_substr($note, 0, 255),
            json_encode($snap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $file, $snap['total'],
            admin_user()['username'] ?? '', substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
        ]);
}

function invoice_store_dir(): string
{
    $dir = ROOT . '/data/invoices';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    if (is_dir($dir) && !is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    return $dir;
}

/** Returns the stored path relative to ROOT, or '' if the folder is not writable (the DB snapshot still exists). */
function invoice_store_file(array $snap): string
{
    $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string)$snap['number']) ?: 'invoice-' . (int)$snap['id'];
    $rel = 'data/invoices/' . (int)$snap['id'] . '-' . $safe . '/v' . (int)$snap['version'] . '.html';
    $dir = invoice_store_dir() . '/' . (int)$snap['id'] . '-' . $safe;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return '';
    return @file_put_contents(ROOT . '/' . $rel, invoice_standalone_html($snap)) !== false ? $rel : '';
}

function invoice_standalone_html(array $snap): string
{
    $css = (string)@file_get_contents(ROOT . '/assets/css/invoice.css');
    $title = e(($snap['number'] ?? 'Invoice') . ' · v' . ($snap['version'] ?? 1));
    return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . $title . '</title><meta name="robots" content="noindex">'
        . '<link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@700;800&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">'
        . '<style>' . $css . '</style></head><body class="inv-standalone">' . invoice_document($snap) . '</body></html>';
}

/* ---------- Status helpers ---------- */

function invoice_display_status(array $inv): array
{
    $s = (string)$inv['status'];
    if (in_array($s, ['sent', 'partial'], true) && !empty($inv['due_date']) && $inv['due_date'] < date('Y-m-d')) {
        return ['overdue', 'Overdue'];
    }
    return [$s, INVOICE_STATUSES[$s] ?? ucfirst($s)];
}

/* ---------- The document ---------- */

function nl_logo_svg(): string
{
    return '<svg class="inv-mark" xmlns="http://www.w3.org/2000/svg" viewBox="-12 -12 524 536" aria-hidden="true">'
        . '<defs><linearGradient id="nlg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#d9a52c"/><stop offset=".45" stop-color="#ffde6e"/><stop offset="1" stop-color="#c8901a"/></linearGradient></defs>'
        . '<g fill="url(#nlg)" stroke="#05050a" stroke-width="14" stroke-linejoin="round">'
        . '<g id="nlh"><polygon points="8,130 48,130 48,272 26,258 3,182"/><polygon points="62,120 100,142 100,338 62,326"/><polygon points="165,14 165,110 108,158 70,104"/><polygon points="108,258 158,298 122,350 122,412 108,396"/></g>'
        . '<use href="#nlh" transform="translate(500 0) scale(-1 1)"/>'
        . '<polygon points="180,0 320,0 320,112 250,130 180,112"/>'
        . '<polygon points="110,172 180,124 250,144 320,124 390,172 390,250 338,292 300,262 250,252 200,262 162,292 110,250"/>'
        . '<path d="M200 270 L250 258 L300 270 L352 310 L372 342 L372 420 L352 446 L148 446 L128 420 L128 342 L148 310 Z"/>'
        . '<polygon points="172,456 328,456 308,504 250,512 192,504"/></g>'
        . '<polygon points="128,190 200,193 190,216 148,214" fill="#fff" stroke="#05050a" stroke-width="8"/>'
        . '<polygon points="372,190 300,193 310,216 352,214" fill="#fff" stroke="#05050a" stroke-width="8"/></svg>';
}

function nl2br_e(?string $s): string
{
    return nl2br(e(trim((string)$s)), false);
}

function fmt_date(?string $d): string
{
    return $d ? date('j M Y', strtotime($d)) : '';
}

/** The printable invoice (A4). Takes a snapshot array (see invoice_snapshot). */
function invoice_document(array $d): string
{
    $cur = (string)$d['currency'];
    $iss = $d['issuer'] ?? invoice_issuer();
    $type = INVOICE_TYPES[$d['doc_type']] ?? 'Invoice';
    $balance = (float)$d['total'] - (float)$d['amount_paid'];
    $isQuote = $d['doc_type'] === 'quotation';
    $status = (string)$d['status'];
    $stamp = match (true) {
        $status === 'void' => ['VOID', 'void'],
        $status === 'paid' => ['PAID', 'paid'],
        $status === 'draft' => ['DRAFT', 'draft'],
        default => null,
    };
    ob_start(); ?>
<article class="inv-paper">
  <?php if ($stamp): ?><div class="inv-stamp <?= $stamp[1] ?>"><?= $stamp[0] ?></div><?php endif; ?>
  <header class="inv-head">
    <div class="inv-brand">
      <?= nl_logo_svg() ?>
      <div>
        <div class="inv-word"><?= e($iss['name']) ?></div>
        <div class="inv-from">
          <?php if ($iss['address']): ?><?= nl2br_e($iss['address']) ?><br><?php endif; ?>
          <?= e(implode('  ·  ', array_filter([$iss['email'], $iss['phone'], $iss['website'] ?? '']))) ?>
          <?php if ($iss['tax_id']): ?><br>PIN: <?= e($iss['tax_id']) ?><?php endif; ?>
        </div>
      </div>
    </div>
    <div class="inv-title">
      <h1><?= e($type) ?></h1>
      <div class="inv-no"><?= e($d['number']) ?></div>
    </div>
  </header>

  <section class="inv-meta">
    <div class="inv-to">
      <span class="inv-k"><?= $isQuote ? 'Prepared for' : 'Bill to' ?></span>
      <?php if ($d['client_company']): ?><strong><?= e($d['client_company']) ?></strong><?php endif; ?>
      <?php if ($d['client_name']): ?><div class="<?= $d['client_company'] ? '' : 'strong' ?>"><?= $d['client_company'] ? 'Attn: ' : '' ?><?= e($d['client_name']) ?></div><?php endif; ?>
      <?php if ($d['client_address']): ?><div><?= nl2br_e($d['client_address']) ?></div><?php endif; ?>
      <div><?= e(implode('  ·  ', array_filter([$d['client_email'], $d['client_phone']]))) ?></div>
      <?php if ($d['client_tax_id']): ?><div>PIN: <?= e($d['client_tax_id']) ?></div><?php endif; ?>
    </div>
    <dl class="inv-facts">
      <div><dt>Date</dt><dd><?= e(fmt_date($d['issue_date'])) ?></dd></div>
      <?php if ($d['due_date']): ?><div><dt><?= $isQuote ? 'Valid until' : 'Due' ?></dt><dd><?= e(fmt_date($d['due_date'])) ?></dd></div><?php endif; ?>
      <?php if ($d['reference']): ?><div><dt>Reference</dt><dd><?= e($d['reference']) ?></dd></div><?php endif; ?>
      <div><dt>Currency</dt><dd><?= e($cur) ?></dd></div>
      <div class="inv-due"><dt><?= $isQuote ? 'Total' : ($d['doc_type'] === 'receipt' ? 'Paid' : 'Amount due') ?></dt><dd><?= e(money($d['doc_type'] === 'receipt' ? $d['amount_paid'] : ($isQuote ? $d['total'] : $balance), $cur)) ?></dd></div>
    </dl>
  </section>

  <?php if ($d['headline'] || trim((string)$d['summary']) !== ''): ?>
  <section class="inv-intro">
    <?php if ($d['headline']): ?><h2><?= e($d['headline']) ?></h2><?php endif; ?>
    <?php if (trim((string)$d['summary']) !== ''): ?><p><?= nl2br_e($d['summary']) ?></p><?php endif; ?>
  </section>
  <?php endif; ?>

  <table class="inv-boq">
    <thead><tr><th class="c-no">#</th><th>Description</th><th class="c-unit">Unit</th><th class="c-num">Qty</th><th class="c-num">Rate</th><th class="c-num">Amount</th></tr></thead>
    <tbody>
    <?php $n = 0; $rows = $d['items'] ?? [];
    foreach ($rows as $i => $it):
        if ($it['kind'] === 'section'): $n = 0; ?>
      <tr class="inv-sec"><td colspan="6"><?= e($it['description']) ?><?php if (trim((string)$it['details']) !== ''): ?><small><?= nl2br_e($it['details']) ?></small><?php endif; ?></td></tr>
    <?php else: $n++; ?>
      <tr>
        <td class="c-no"><?= $n ?></td>
        <td><strong><?= e($it['description']) ?></strong><?php if (trim((string)$it['details']) !== ''): ?><small><?= nl2br_e($it['details']) ?></small><?php endif; ?></td>
        <td class="c-unit"><?= e($it['unit']) ?></td>
        <td class="c-num"><?= e(qty_fmt($it['qty'])) ?></td>
        <td class="c-num"><?= e(money($it['rate'], $cur, false)) ?></td>
        <td class="c-num"><?= e(money($it['amount'], $cur, false)) ?></td>
      </tr>
    <?php endif; endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="inv-empty">No items yet.</td></tr><?php endif; ?>
    </tbody>
  </table>

  <section class="inv-bottom">
    <div class="inv-notes">
      <?php if (trim((string)$d['payment_info']) !== '' && !in_array($d['doc_type'], ['receipt'], true)): ?>
        <div class="inv-block"><span class="inv-k">How to pay</span><p><?= nl2br_e($d['payment_info']) ?></p></div>
      <?php endif; ?>
      <?php if (trim((string)$d['notes']) !== ''): ?>
        <div class="inv-block"><span class="inv-k">Notes</span><p><?= nl2br_e($d['notes']) ?></p></div>
      <?php endif; ?>
    </div>
    <table class="inv-totals">
      <tr><th>Subtotal</th><td><?= e(money($d['subtotal'], $cur, false)) ?></td></tr>
      <?php if ((float)$d['discount_total'] > 0): ?>
        <tr><th>Discount<?= $d['discount_type'] === 'percent' ? ' (' . e(qty_fmt($d['discount_value'])) . '%)' : '' ?></th><td>−<?= e(money($d['discount_total'], $cur, false)) ?></td></tr>
      <?php endif; ?>
      <?php if ((float)$d['tax_rate'] > 0): ?>
        <tr><th><?= e($d['tax_label'] ?: 'Tax') ?> (<?= e(qty_fmt($d['tax_rate'])) ?>%)</th><td><?= e(money($d['tax_total'], $cur, false)) ?></td></tr>
      <?php endif; ?>
      <tr class="inv-grand"><th>Total</th><td><?= e(money($d['total'], $cur)) ?></td></tr>
      <?php if ((float)$d['amount_paid'] > 0 && !$isQuote): ?>
        <tr><th>Paid</th><td>−<?= e(money($d['amount_paid'], $cur, false)) ?></td></tr>
        <tr class="inv-balance"><th>Balance due</th><td><?= e(money($balance, $cur)) ?></td></tr>
      <?php endif; ?>
    </table>
  </section>

  <?php if (trim((string)$d['terms']) !== ''): ?>
  <section class="inv-terms"><span class="inv-k">Terms</span><p><?= nl2br_e($d['terms']) ?></p></section>
  <?php endif; ?>

  <footer class="inv-foot">
    <span><?= e($iss['footer'] ?: 'Thank you for building with ' . $iss['name'] . '.') ?></span>
    <span><?= e($d['number']) ?> · v<?= (int)$d['version'] ?></span>
  </footer>
</article>
<?php
    return (string)ob_get_clean();
}
