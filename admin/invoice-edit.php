<?php
declare(strict_types=1);
require __DIR__ . '/_admin.php';
require __DIR__ . '/_invoice.php';
require_admin();
post_guard();
$pdo = db();
ensure_invoice_schema($pdo);

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$origId = $id;

/* ---------- Save ---------- */
if (($_POST['action'] ?? '') === 'save') {
    $user = admin_user()['username'] ?? '';
    try {
        $str = fn(string $k, int $max) => mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max);
        $txt = fn(string $k) => mb_substr(trim(str_replace("\r\n", "\n", (string)($_POST[$k] ?? ''))), 0, 20000);
        $date = function (string $k, bool $required) {
            $v = trim((string)($_POST[$k] ?? ''));
            if ($v === '') {
                if ($required) throw new RuntimeException('Issue date is required.');
                return null;
            }
            $d = DateTime::createFromFormat('!Y-m-d', $v);
            if (!$d || $d->format('Y-m-d') !== $v) throw new RuntimeException('Dates must be valid (YYYY-MM-DD).');
            return $v;
        };

        $currency = strtoupper($str('currency', 3));
        if (!isset(CURRENCIES[$currency])) throw new RuntimeException('Pick a currency from the list.');
        $docType = (string)($_POST['doc_type'] ?? 'invoice');
        if (!isset(INVOICE_TYPES[$docType])) $docType = 'invoice';
        $status = (string)($_POST['status'] ?? 'draft');
        if (!isset(INVOICE_STATUSES[$status])) $status = 'draft';
        $discountType = in_array($_POST['discount_type'] ?? '', ['percent', 'amount'], true) ? $_POST['discount_type'] : 'none';

        /* BOQ rows arrive as JSON from the editor. */
        $raw = json_decode((string)($_POST['items_json'] ?? '[]'), true);
        if (!is_array($raw)) throw new RuntimeException('The bill of quantities could not be read. Try again.');
        $items = [];
        foreach (array_slice($raw, 0, 500) as $r) {
            if (!is_array($r)) continue;
            $kind = ($r['kind'] ?? '') === 'section' ? 'section' : 'item';
            $desc = mb_substr(trim((string)($r['description'] ?? '')), 0, 255);
            $details = mb_substr(trim((string)($r['details'] ?? '')), 0, 5000);
            if ($desc === '' && $details === '') continue;
            if ($desc === '') throw new RuntimeException('Every line needs a description.');
            $items[] = [
                'kind' => $kind, 'description' => $desc, 'details' => $details,
                'unit' => $kind === 'item' ? mb_substr(trim((string)($r['unit'] ?? '')), 0, 30) : '',
                'qty'  => $kind === 'item' ? round(max(-1e9, min(1e9, (float)($r['qty'] ?? 0))), 3) : 0,
                'rate' => $kind === 'item' ? round(max(-1e12, min(1e12, (float)($r['rate'] ?? 0))), 2) : 0,
            ];
        }
        if (!array_filter($items, fn($i) => $i['kind'] === 'item')) throw new RuntimeException('Add at least one line item to the bill of quantities.');

        $discountValue = round(max(0, (float)($_POST['discount_value'] ?? 0)), 2);
        $taxRate = round(max(0, min(100, (float)($_POST['tax_rate'] ?? 0))), 3);
        [$items, $totals] = invoice_compute($items, $discountType, $discountValue, $taxRate, $currency);
        foreach (array_merge(array_column($items, 'amount'), array_values($totals)) as $amt) {
            if (abs($amt) >= 1e12) throw new RuntimeException('One of the amounts is too large. Check the quantities and rates.');
        }
        $amountPaid = round(max(0, (float)($_POST['amount_paid'] ?? 0)), 2);

        $data = [
            'number'         => $str('number', 40),
            'doc_type'       => $docType,
            'status'         => $status,
            'currency'       => $currency,
            'headline'       => $str('headline', 200),
            'summary'        => $txt('summary'),
            'reference'      => $str('reference', 100),
            'issue_date'     => $date('issue_date', true),
            'due_date'       => $date('due_date', false),
            'client_name'    => $str('client_name', 160),
            'client_company' => $str('client_company', 160),
            'client_email'   => $str('client_email', 160),
            'client_phone'   => $str('client_phone', 60),
            'client_address' => $txt('client_address'),
            'client_tax_id'  => $str('client_tax_id', 60),
            'discount_type'  => $discountType,
            'discount_value' => $discountType === 'none' ? 0 : $discountValue,
            'tax_label'      => $str('tax_label', 30),
            'tax_rate'       => $taxRate,
            'amount_paid'    => $amountPaid,
            'notes'          => $txt('notes'),
            'payment_info'   => $txt('payment_info'),
            'terms'          => $txt('terms'),
        ] + $totals;

        if ($data['client_name'] === '' && $data['client_company'] === '') throw new RuntimeException('Add the client name or company.');
        if ($data['client_email'] !== '' && !filter_var($data['client_email'], FILTER_VALIDATE_EMAIL)) throw new RuntimeException('The client email does not look valid.');
        if ($data['due_date'] && $data['due_date'] < $data['issue_date']) throw new RuntimeException('The due date is before the issue date.');
        if ($data['number'] === '') $data['number'] = next_invoice_number($pdo, $docType);

        $pdo->beginTransaction();
        $dup = $pdo->prepare('SELECT id FROM invoices WHERE number = ? AND id <> ?');
        $dup->execute([$data['number'], $id]);
        if ($dup->fetchColumn()) throw new RuntimeException('Number ' . $data['number'] . ' is already used by another invoice.');

        if ($id) {
            $st = $pdo->prepare('SELECT * FROM invoices WHERE id = ? FOR UPDATE');
            $st->execute([$id]);
            $current = $st->fetch() ?: throw new RuntimeException('Invoice not found.');
            if ((int)($_POST['version'] ?? 0) !== (int)$current['version']) {
                throw new RuntimeException('This invoice was changed elsewhere (now at version ' . (int)$current['version'] . '). Reload the page to see the latest, then make your edits again.');
            }
            $old = latest_snapshot($pdo, invoice_load($pdo, $id));
            $data['version'] = (int)$current['version'] + 1;
            $data['updated_by'] = $user;
            $set = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($data)));
            $pdo->prepare("UPDATE invoices SET $set WHERE id = :id")->execute($data + ['id' => $id]);
            save_invoice_items($pdo, $id, $items);
            $inv = invoice_load($pdo, $id);
            $changes = invoice_diff($old, invoice_snapshot($inv));
            if (!$changes) {
                $pdo->rollBack();
                flash('No changes to save.', 'warn');
                redirect('invoice-view.php?id=' . $id);
            }
            invoice_record_revision($pdo, $inv, 'updated', $changes, $str('change_note', 255));
            $pdo->commit();
            flash('Saved ' . $inv['number'] . ' as version ' . $inv['version'] . '.');
        } else {
            $data['version'] = 1;
            $data['created_by'] = $data['updated_by'] = $user;
            $cols = array_keys($data);
            $pdo->prepare('INSERT INTO invoices (' . implode(', ', $cols) . ') VALUES (:' . implode(', :', $cols) . ')')->execute($data);
            $id = (int)$pdo->lastInsertId();
            save_invoice_items($pdo, $id, $items);
            $inv = invoice_load($pdo, $id);
            invoice_record_revision($pdo, $inv, 'created', ['Invoice created'], $str('change_note', 255));
            $pdo->commit();
            flash('Created ' . $inv['number'] . '.');
        }
        redirect('invoice-view.php?id=' . $id);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        /* Keep what was typed so nothing is lost on a validation error. */
        $_SESSION['invoice_draft'] = ['id' => $origId, 'post' => $_POST];
        flash($ex instanceof RuntimeException ? $ex->getMessage() : 'Could not save: ' . $ex->getMessage(), 'err');
        redirect('invoice-edit.php?' . ($origId ? 'id=' . $origId . '&' : '') . 'retry=1');
    }
}

/* ---------- Form data ---------- */
if ($id) {
    $inv = invoice_load($pdo, $id);
    if (!$inv) { flash('Invoice not found.', 'err'); redirect('invoices.php'); }
} else {
    $tax = S('invoice_tax_rate');
    $inv = [
        'id' => 0, 'number' => next_invoice_number($pdo), 'doc_type' => 'invoice', 'status' => 'draft',
        'currency' => S('invoice_currency') ?: 'KES', 'headline' => '', 'summary' => '', 'reference' => '',
        'issue_date' => date('Y-m-d'), 'due_date' => date('Y-m-d', strtotime('+' . max(0, (int)(S('invoice_due_days') ?: 14)) . ' days')),
        'client_name' => '', 'client_company' => '', 'client_email' => '', 'client_phone' => '', 'client_address' => '', 'client_tax_id' => '',
        'discount_type' => 'none', 'discount_value' => 0, 'tax_label' => S('invoice_tax_label') ?: 'VAT', 'tax_rate' => $tax === '' ? 16 : (float)$tax,
        'amount_paid' => 0, 'notes' => '', 'payment_info' => S('invoice_payment'), 'terms' => S('invoice_terms'), 'version' => 0,
        'items' => [['kind' => 'item', 'description' => '', 'details' => '', 'unit' => '', 'qty' => 1, 'rate' => 0]],
    ];
}
/* Restore typed values after a failed save. */
if (isset($_GET['retry']) && ($draft = $_SESSION['invoice_draft'] ?? null) && (int)$draft['id'] === $id) {
    foreach (array_keys(INVOICE_TRACKED) as $k) if (isset($draft['post'][$k])) $inv[$k] = $draft['post'][$k];
    $rows = json_decode((string)($draft['post']['items_json'] ?? ''), true);
    if (is_array($rows)) $inv['items'] = $rows;
    $inv['change_note'] = $draft['post']['change_note'] ?? '';
}
unset($_SESSION['invoice_draft']);

/* Past clients for autofill: latest details per client. */
$clients = [];
foreach ($pdo->query('SELECT client_name, client_company, client_email, client_phone, client_address, client_tax_id FROM invoices ORDER BY id DESC LIMIT 500') as $c) {
    $key = $c['client_company'] ?: $c['client_name'];
    if ($key !== '' && !isset($clients[$key])) $clients[$key] = $c;
}
foreach ($pdo->query("SELECT name FROM items WHERE type IN ('client','partner') ORDER BY name") as $c) {
    if (!isset($clients[$c['name']])) $clients[$c['name']] = ['client_company' => $c['name']];
}

$numbers = [];
foreach (array_keys(INVOICE_TYPES) as $t) $numbers[$t] = $id ? null : next_invoice_number($pdo, $t);

$title = $id ? 'Edit ' . $inv['number'] : 'New invoice';
admin_head($title, 'invoices');
?>
<form method="post" class="inv-editor" id="invEditor" data-clients='<?= e(json_encode($clients, JSON_UNESCAPED_UNICODE)) ?>' data-numbers='<?= e(json_encode($numbers)) ?>' data-currencies='<?= e(json_encode(array_map(fn($c) => $c[2], CURRENCIES))) ?>'>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="id" value="<?= (int)$inv['id'] ?>">
  <input type="hidden" name="version" value="<?= (int)$inv['version'] ?>">
  <input type="hidden" name="items_json" id="itemsJson">

  <div class="inv-cols">
    <div class="inv-main">
      <section class="panel form">
        <h2>Document</h2>
        <div class="grid3">
          <label>Type<select name="doc_type" id="docType">
            <?php foreach (INVOICE_TYPES as $k => $l): ?><option value="<?= $k ?>"<?= $inv['doc_type'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
          </select></label>
          <label>Number<input name="number" id="invNumber" value="<?= e($inv['number']) ?>" maxlength="40" placeholder="Auto"></label>
          <label>Status<select name="status">
            <?php foreach (INVOICE_STATUSES as $k => $l): ?><option value="<?= $k ?>"<?= $inv['status'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
          </select></label>
          <label>Currency<select name="currency" id="currency">
            <?php foreach (CURRENCIES as $k => [$l]): ?><option value="<?= $k ?>"<?= $inv['currency'] === $k ? ' selected' : '' ?>><?= $k ?> · <?= e($l) ?></option><?php endforeach; ?>
          </select></label>
          <label>Issue date *<input type="date" name="issue_date" value="<?= e($inv['issue_date']) ?>" required></label>
          <label><span id="dueLabel">Due date</span><input type="date" name="due_date" value="<?= e($inv['due_date'] ?? '') ?>"></label>
          <label class="span3">Reference / PO number<input name="reference" value="<?= e($inv['reference']) ?>" maxlength="100" placeholder="Optional, e.g. PO-2291 or the project name"></label>
        </div>
      </section>

      <section class="panel form">
        <h2>Headline &amp; details</h2>
        <label>Headline<input name="headline" value="<?= e($inv['headline']) ?>" maxlength="200" placeholder="e.g. Website and CMS build, phase 1"></label>
        <label>Details<textarea name="summary" rows="3" placeholder="A short description of the work this invoice covers."><?= e($inv['summary']) ?></textarea></label>
      </section>

      <section class="panel form">
        <div class="bar"><h2>Client</h2><span class="muted small">Start typing a past client to fill their details.</span></div>
        <div class="grid2">
          <label>Company<input name="client_company" id="clientCompany" list="clientList" value="<?= e($inv['client_company']) ?>" maxlength="160" autocomplete="off"></label>
          <label>Contact name<input name="client_name" value="<?= e($inv['client_name']) ?>" maxlength="160"></label>
          <label>Email<input type="email" name="client_email" value="<?= e($inv['client_email']) ?>" maxlength="160"></label>
          <label>Phone<input name="client_phone" value="<?= e($inv['client_phone']) ?>" maxlength="60"></label>
          <label>Address<textarea name="client_address" rows="2"><?= e($inv['client_address']) ?></textarea></label>
          <label>Tax PIN (optional)<input name="client_tax_id" value="<?= e($inv['client_tax_id']) ?>" maxlength="60"></label>
        </div>
        <datalist id="clientList"><?php foreach (array_keys($clients) as $c): ?><option value="<?= e($c) ?>"></option><?php endforeach; ?></datalist>
      </section>

      <section class="panel">
        <div class="bar"><h2>Bill of quantities</h2><span class="muted small">Drag ⋮⋮ to reorder. Use a section to group lines.</span></div>
        <div class="boq" id="boq">
          <div class="boq-head"><span></span><span>Description</span><span>Unit</span><span>Qty</span><span>Rate</span><span class="r">Amount</span><span></span></div>
          <div class="boq-rows" id="boqRows"></div>
        </div>
        <div class="actions">
          <button type="button" class="btn sm" data-add="item">+ Line item</button>
          <button type="button" class="btn sm ghost" data-add="section">+ Section heading</button>
        </div>
        <script type="application/json" id="boqData"><?= json_encode(array_values($inv['items']), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
      </section>

      <section class="panel form">
        <h2>Payment, notes &amp; terms</h2>
        <label>How to pay<textarea name="payment_info" rows="3" placeholder="M-Pesa paybill, bank details…"><?= e($inv['payment_info']) ?></textarea></label>
        <label>Notes to the client<textarea name="notes" rows="2"><?= e($inv['notes']) ?></textarea></label>
        <label>Terms<textarea name="terms" rows="3"><?= e($inv['terms']) ?></textarea></label>
        <p class="muted small">Defaults for new invoices come from <a href="settings.php">Settings → Invoices</a>.</p>
      </section>
    </div>

    <aside class="inv-side">
      <section class="panel form inv-sum">
        <h2>Totals</h2>
        <div class="grid2">
          <label>Discount<select name="discount_type" id="discType">
            <option value="none"<?= $inv['discount_type'] === 'none' ? ' selected' : '' ?>>None</option>
            <option value="percent"<?= $inv['discount_type'] === 'percent' ? ' selected' : '' ?>>Percent</option>
            <option value="amount"<?= $inv['discount_type'] === 'amount' ? ' selected' : '' ?>>Fixed amount</option>
          </select></label>
          <label>Value<input type="number" name="discount_value" id="discValue" step="0.01" min="0" value="<?= e((float)$inv['discount_value']) ?>"></label>
          <label>Tax label<input name="tax_label" value="<?= e($inv['tax_label']) ?>" maxlength="30"></label>
          <label>Tax rate %<input type="number" name="tax_rate" id="taxRate" step="0.001" min="0" max="100" value="<?= e((float)$inv['tax_rate']) ?>"></label>
          <label class="span2">Amount paid so far<input type="number" name="amount_paid" id="amountPaid" step="0.01" min="0" value="<?= e((float)$inv['amount_paid']) ?>"></label>
        </div>
        <dl class="sum-lines">
          <div><dt>Subtotal</dt><dd id="sSub">0.00</dd></div>
          <div id="sDiscRow"><dt>Discount</dt><dd id="sDisc">0.00</dd></div>
          <div id="sTaxRow"><dt>Tax</dt><dd id="sTax">0.00</dd></div>
          <div class="grand"><dt>Total</dt><dd id="sTotal">0.00</dd></div>
          <div id="sBalRow"><dt>Balance due</dt><dd id="sBal">0.00</dd></div>
        </dl>
        <?php if ($id): ?>
          <label>What changed? (optional, saved in the history)<input name="change_note" value="<?= e($inv['change_note'] ?? '') ?>" maxlength="255" placeholder="e.g. Client asked to add hosting"></label>
        <?php endif; ?>
        <div class="actions">
          <button class="btn" type="submit"><?= $id ? 'Save as version ' . ((int)$inv['version'] + 1) : 'Generate invoice' ?></button>
          <a class="btn ghost" href="<?= $id ? 'invoice-view.php?id=' . (int)$id : 'invoices.php' ?>">Cancel</a>
        </div>
        <?php if ($id): ?><p class="muted small">Every save keeps the previous version in the history.</p><?php endif; ?>
      </section>
    </aside>
  </div>
</form>
<script src="<?= e(asset('js/invoice-editor.js', '../')) ?>"></script>
<?php admin_foot(); ?>
