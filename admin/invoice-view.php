<?php
declare(strict_types=1);
require __DIR__ . '/_admin.php';
require __DIR__ . '/_invoice.php';
require_admin();
$pdo = db();
ensure_invoice_schema($pdo);

$id = (int)($_GET['id'] ?? 0);
$inv = invoice_load($pdo, $id);
if (!$inv) { flash('Invoice not found.', 'err'); redirect('invoices.php'); }

$st = $pdo->prepare('SELECT id, version, action, summary, note, file, total, changed_by, created_at FROM invoice_revisions WHERE invoice_id = ? ORDER BY version DESC');
$st->execute([$id]);
$revisions = $st->fetchAll();
$latest = (int)$inv['version'];

/* Which version to show: the live one by default, or ?v=N from the history. */
$v = isset($_GET['v']) ? (int)$_GET['v'] : $latest;
$snap = null;
if ($v !== $latest || isset($_GET['download'])) {
    $st = $pdo->prepare('SELECT snapshot, file FROM invoice_revisions WHERE invoice_id = ? AND version = ?');
    $st->execute([$id, $v]);
    $rev = $st->fetch();
    if (!$rev) { flash('Version ' . $v . ' does not exist.', 'err'); redirect('invoice-view.php?id=' . $id); }
    $snap = json_decode((string)$rev['snapshot'], true);
    if (isset($_GET['download'])) {
        /* The stored file is the exact copy saved at that version; rebuild it from the DB snapshot if the file is gone. */
        $path = $rev['file'] && str_starts_with($rev['file'], 'data/invoices/') && !str_contains($rev['file'], '..') ? ROOT . '/' . $rev['file'] : '';
        $html = $path && is_file($path) ? (string)file_get_contents($path) : invoice_standalone_html($snap);
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $snap['number']) . '_v' . $v . '.html';
        header('Content-Type: text/html; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Cache-Control: private, no-store');
        exit($html);
    }
}
if (!$snap) {
    /* The live view uses the snapshot of the latest version, so company details match what was issued. */
    $st = $pdo->prepare('SELECT snapshot FROM invoice_revisions WHERE invoice_id = ? AND version = ?');
    $st->execute([$id, $latest]);
    $snap = json_decode((string)$st->fetchColumn(), true) ?: invoice_snapshot($inv);
}
$isOld = $v !== $latest;
[$sk, $sl] = invoice_display_status($inv);
$csrf = csrf_field();

admin_head($inv['number'], 'invoices');
?>
<link rel="stylesheet" href="<?= e(asset('css/invoice.css', '../')) ?>">
<div class="inv-toolbar no-print">
  <div class="inv-tb-left">
    <a class="btn sm ghost" href="invoices.php">← All invoices</a>
    <span class="st st-<?= e($sk) ?>"><?= e($sl) ?></span>
    <span class="muted small"><?= e(INVOICE_TYPES[$inv['doc_type']] ?? '') ?> · version <?= $latest ?> · updated <?= e(date('j M Y, H:i', strtotime($inv['updated_at']))) ?> by <?= e($inv['updated_by'] ?: '—') ?></span>
  </div>
  <div class="inv-tb-right">
    <button class="btn sm" type="button" data-print data-title="<?= e($snap['number'] . ($isOld ? '_v' . $v : '')) ?>">Print / Save PDF</button>
    <a class="btn sm ghost" href="invoice-view.php?id=<?= $id ?>&v=<?= $v ?>&download=1">Download copy</a>
    <?php if (!$isOld): ?><a class="btn sm ghost" href="invoice-edit.php?id=<?= $id ?>">Edit</a><?php endif; ?>
  </div>
</div>

<?php if ($isOld): ?>
  <p class="note warn no-print">You are looking at version <?= $v ?> of <?= $latest ?>, saved <?= e(date('j M Y, H:i', strtotime((string)($snap['updated_at'] ?? 'now')))) ?>. <a href="invoice-view.php?id=<?= $id ?>">Back to the current version</a></p>
<?php endif; ?>

<div class="inv-layout">
  <div class="inv-stage"><?= invoice_document($snap) ?></div>

  <aside class="inv-aside no-print">
    <?php if (!$isOld): ?>
    <section class="panel">
      <h2>Quick actions</h2>
      <div class="qa">
        <?php foreach (['sent' => 'Mark sent', 'paid' => 'Mark paid', 'void' => 'Void'] as $to => $label):
            if ($inv['status'] === $to) continue; ?>
          <form method="post" action="invoices.php"<?= $to === 'void' ? ' onsubmit="return confirm(\'Void ' . e($inv['number']) . '? It stays in the history.\')"' : '' ?>>
            <?= $csrf ?><input type="hidden" name="action" value="status"><input type="hidden" name="to" value="<?= $to ?>">
            <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="back" value="view">
            <button class="btn sm <?= $to === 'void' ? 'danger' : ($to === 'paid' ? '' : 'ghost') ?>" type="submit"><?= $label ?></button>
          </form>
        <?php endforeach; ?>
        <form method="post" action="invoices.php"><?= $csrf ?><input type="hidden" name="action" value="duplicate"><input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn sm ghost" type="submit">Duplicate</button></form>
        <?php if ($inv['status'] === 'draft'): ?>
          <form method="post" action="invoices.php" onsubmit="return confirm('Delete draft <?= e($inv['number']) ?> and its history? This cannot be undone.')"><?= $csrf ?>
            <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $id ?>">
            <button class="btn sm danger" type="submit">Delete draft</button></form>
        <?php endif; ?>
      </div>
      <?php if ($inv['client_email']): ?>
        <a class="btn sm ghost qa-mail" href="mailto:<?= e($inv['client_email']) ?>?subject=<?= rawurlencode((INVOICE_TYPES[$inv['doc_type']] ?? 'Invoice') . ' ' . $inv['number'] . ' from ' . (S('invoice_company') ?: S('site_name'))) ?>&body=<?= rawurlencode('Hi ' . ($inv['client_name'] ?: 'there') . ",\n\nPlease find attached " . strtolower(INVOICE_TYPES[$inv['doc_type']] ?? 'invoice') . ' ' . $inv['number'] . ' for ' . money($inv['total'], $inv['currency']) . ($inv['due_date'] ? ', due ' . fmt_date($inv['due_date']) : '') . ".\n\nThank you,\n" . (S('invoice_company') ?: S('site_name'))) ?>">Email client (attach the PDF)</a>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="panel">
      <h2>History</h2>
      <ol class="hist">
        <?php foreach ($revisions as $r): ?>
          <li class="<?= (int)$r['version'] === $v ? 'on' : '' ?>">
            <div class="hist-top">
              <a href="invoice-view.php?id=<?= $id ?>&v=<?= (int)$r['version'] ?>"><b>v<?= (int)$r['version'] ?></b> · <?= e(ucfirst($r['action'])) ?></a>
              <a class="dl" href="invoice-view.php?id=<?= $id ?>&v=<?= (int)$r['version'] ?>&download=1" title="Download this version">↓</a>
            </div>
            <small class="muted"><?= e(date('j M Y, H:i', strtotime($r['created_at']))) ?> · <?= e($r['changed_by'] ?: '—') ?> · <?= e(money($r['total'], $inv['currency'])) ?></small>
            <?php if ($r['note']): ?><p class="hist-note">“<?= e($r['note']) ?>”</p><?php endif; ?>
            <?php if ($r['summary']): ?><ul><?php foreach (explode("\n", $r['summary']) as $line): ?><li><?= e($line) ?></li><?php endforeach; ?></ul><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ol>
    </section>
  </aside>
</div>
<script>
document.querySelector('[data-print]')?.addEventListener('click', e => {
  const t = document.title;
  document.title = e.currentTarget.dataset.title; // becomes the PDF file name
  window.print();
  setTimeout(() => { document.title = t; }, 500);
});
</script>
<?php admin_foot(); ?>
