<?php
declare(strict_types=1);
require __DIR__ . '/_admin.php';
require __DIR__ . '/_invoice.php';
require_admin();
post_guard();
$pdo = db();
ensure_invoice_schema($pdo);

/* ---------- Actions ---------- */
$action = $_POST['action'] ?? '';
$id = (int)($_POST['id'] ?? 0);
try {
    if ($action === 'status' && $id) {
        $to = (string)($_POST['to'] ?? '');
        if (!isset(INVOICE_STATUSES[$to])) throw new RuntimeException('Unknown status.');
        $pdo->beginTransaction();
        $inv = invoice_load($pdo, $id) ?: throw new RuntimeException('Invoice not found.');
        $old = latest_snapshot($pdo, $inv);
        $inv['status'] = $to;
        if ($to === 'paid') $inv['amount_paid'] = $inv['total'];
        $inv['version'] = (int)$inv['version'] + 1;
        $inv['updated_by'] = admin_user()['username'] ?? '';
        $pdo->prepare('UPDATE invoices SET status = ?, amount_paid = ?, version = ?, updated_by = ? WHERE id = ?')
            ->execute([$to, $inv['amount_paid'], $inv['version'], $inv['updated_by'], $id]);
        invoice_record_revision($pdo, $inv, 'status', invoice_diff($old, invoice_snapshot($inv)));
        $pdo->commit();
        flash($inv['number'] . ' marked ' . strtolower(INVOICE_STATUSES[$to]) . '.');
        redirect(($_POST['back'] ?? '') === 'view' ? 'invoice-view.php?id=' . $id : 'invoices.php');
    }
    if ($action === 'duplicate' && $id) {
        $src = invoice_load($pdo, $id) ?: throw new RuntimeException('Invoice not found.');
        $pdo->beginTransaction();
        $copy = $src;
        unset($copy['id'], $copy['items'], $copy['created_at'], $copy['updated_at']);
        $copy['number'] = next_invoice_number($pdo, $src['doc_type']);
        $copy['status'] = 'draft';
        $copy['amount_paid'] = 0;
        $copy['issue_date'] = date('Y-m-d');
        $copy['due_date'] = $src['due_date'] && $src['issue_date']
            ? date('Y-m-d', strtotime('+' . max(0, (int)((strtotime($src['due_date']) - strtotime($src['issue_date'])) / 86400)) . ' days'))
            : null;
        $copy['version'] = 1;
        $copy['created_by'] = $copy['updated_by'] = admin_user()['username'] ?? '';
        $cols = array_keys($copy);
        $pdo->prepare('INSERT INTO invoices (' . implode(', ', $cols) . ') VALUES (:' . implode(', :', $cols) . ')')->execute($copy);
        $newId = (int)$pdo->lastInsertId();
        save_invoice_items($pdo, $newId, $src['items']);
        $fresh = invoice_load($pdo, $newId);
        invoice_record_revision($pdo, $fresh, 'created', ['Duplicated from ' . $src['number']]);
        $pdo->commit();
        flash('Copied ' . $src['number'] . ' to ' . $fresh['number'] . '. Edit the copy below.');
        redirect('invoice-edit.php?id=' . $newId);
    }
    if ($action === 'delete' && $id) {
        $inv = invoice_load($pdo, $id) ?: throw new RuntimeException('Invoice not found.');
        if ($inv['status'] !== 'draft') throw new RuntimeException('Only drafts can be deleted. Mark ' . $inv['number'] . ' as void instead, so its history is kept.');
        $pdo->prepare('DELETE FROM invoices WHERE id = ?')->execute([$id]);
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string)$inv['number']);
        $dir = ROOT . '/data/invoices/' . $id . '-' . $safe;
        if (is_dir($dir)) {
            foreach (glob($dir . '/*.html') ?: [] as $f) @unlink($f);
            @rmdir($dir);
        }
        flash('Draft ' . $inv['number'] . ' deleted.');
        redirect('invoices.php');
    }
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    flash($ex instanceof RuntimeException ? $ex->getMessage() : 'Could not complete that: ' . $ex->getMessage(), 'err');
    redirect('invoices.php');
}

/* ---------- Filters ---------- */
$status = (string)($_GET['status'] ?? '');
$q = trim((string)($_GET['q'] ?? ''));
$where = []; $args = [];
if ($status === 'overdue') {
    $where[] = "status IN ('sent','partial') AND due_date < CURDATE()";
} elseif (isset(INVOICE_STATUSES[$status])) {
    $where[] = 'status = ?'; $args[] = $status;
}
if ($q !== '') {
    $where[] = '(number LIKE ? OR client_name LIKE ? OR client_company LIKE ? OR headline LIKE ? OR reference LIKE ?)';
    array_push($args, ...array_fill(0, 5, '%' . $q . '%'));
}
$st = $pdo->prepare('SELECT * FROM invoices' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY issue_date DESC, id DESC LIMIT 300');
$st->execute($args);
$rows = $st->fetchAll();

/* Outstanding per currency (sent + part paid), and paid this year. */
$owed = $pdo->query("SELECT currency, SUM(total - amount_paid) amt, COUNT(*) n FROM invoices WHERE status IN ('sent','partial') AND doc_type IN ('invoice','proforma') GROUP BY currency")->fetchAll();
$paid = $pdo->query("SELECT currency, SUM(amount_paid) amt FROM invoices WHERE status IN ('paid','partial') AND doc_type IN ('invoice','proforma','receipt') AND YEAR(issue_date) = YEAR(CURDATE()) GROUP BY currency")->fetchAll();

admin_head('Invoices', 'invoices');
?>
<div class="stats inv-stats">
  <div class="stat panel" style="--c:#f4c542"><b><?= count($rows) ?></b><span><?= $status || $q ? 'Matching documents' : 'Documents' ?></span></div>
  <div class="stat panel" style="--c:#ff6b4a"><b class="sm"><?= $owed ? implode('<br>', array_map(fn($r) => e(money($r['amt'], $r['currency'])), $owed)) : '0' ?></b><span>Outstanding</span></div>
  <div class="stat panel" style="--c:#22e3c9"><b class="sm"><?= $paid ? implode('<br>', array_map(fn($r) => e(money($r['amt'], $r['currency'])), $paid)) : '0' ?></b><span>Collected in <?= date('Y') ?></span></div>
</div>

<div class="bar">
  <form class="inv-filter" method="get">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search number, client, headline…">
    <select name="status" onchange="this.form.submit()">
      <option value="">All statuses</option>
      <?php foreach (INVOICE_STATUSES + ['overdue' => 'Overdue'] as $k => $l): ?><option value="<?= $k ?>"<?= $status === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
    </select>
    <button class="btn ghost sm" type="submit">Filter</button>
  </form>
  <a class="btn" href="invoice-edit.php">+ New invoice</a>
</div>

<?php if (!$rows): ?>
  <div class="panel empty"><div data-monkey class="empty-monkey"></div>
    <p><?= $status || $q ? 'No invoices match that filter.' : 'No invoices yet. Create the first one and it is saved here with its full history.' ?></p>
    <a class="btn" href="invoice-edit.php">Create an invoice</a></div>
<?php else: ?>
<table class="table inv-table">
  <thead><tr><th>Number</th><th>Client</th><th>Issued</th><th>Due</th><th class="num">Total</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): [$sk, $sl] = invoice_display_status($r); ?>
    <tr>
      <td><a href="invoice-view.php?id=<?= (int)$r['id'] ?>"><b><?= e($r['number']) ?></b></a><br><small class="muted"><?= e(INVOICE_TYPES[$r['doc_type']] ?? $r['doc_type']) ?> · v<?= (int)$r['version'] ?></small></td>
      <td><b><?= e($r['client_company'] ?: $r['client_name'] ?: '—') ?></b><?php if ($r['headline']): ?><br><small class="muted"><?= e(mb_strimwidth($r['headline'], 0, 60, '…')) ?></small><?php endif; ?></td>
      <td><?= e(fmt_date($r['issue_date'])) ?></td>
      <td><?= e(fmt_date($r['due_date']) ?: '—') ?></td>
      <td class="num"><b><?= e(money($r['total'], $r['currency'])) ?></b><?php if ((float)$r['amount_paid'] > 0 && $r['status'] !== 'paid'): ?><br><small class="muted">Paid <?= e(money($r['amount_paid'], $r['currency'], false)) ?></small><?php endif; ?></td>
      <td><span class="st st-<?= e($sk) ?>"><?= e($sl) ?></span></td>
      <td class="row-actions">
        <a class="btn sm ghost" href="invoice-view.php?id=<?= (int)$r['id'] ?>">View</a>
        <a class="btn sm ghost" href="invoice-edit.php?id=<?= (int)$r['id'] ?>">Edit</a>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
<?php admin_foot(); ?>
