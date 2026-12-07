<?php
declare(strict_types=1);
session_start();
date_default_timezone_set('Asia/Kolkata');
require __DIR__ . '/../src/app.php';

db();
generate_charges(); // new month? add this month's rent automatically

$msg = $err = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    try {
        if (($_POST['action'] ?? '') === 'pay') { add_payment((int) $_POST['tenant'], (int) $_POST['amount'], (string) $_POST['method'], (string) $_POST['date'], (string) ($_POST['note'] ?? '')); $_SESSION['msg'] = 'Payment recorded.'; }
        if (($_POST['action'] ?? '') === 'tenant') { add_tenant($_POST); $_SESSION['msg'] = 'Tenant added.'; }
        header('Location: ./'); exit;
    } catch (InvalidArgumentException $ex) { $err = $ex->getMessage(); }
}
$msg = $_SESSION['msg'] ?? null; unset($_SESSION['msg']);

$rows = ledger();
$month = date('Y-m');
$s = db()->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE paid_on LIKE ?"); $s->execute(["$month%"]);
$collected = (int) $s->fetchColumn();
$expected = array_sum(array_column($rows, 'rent'));
$outstanding = array_sum(array_map(fn($r) => max(0, $r['charged'] - $r['paid']), $rows));
$overdue = array_filter($rows, fn($r) => $r['charged'] - $r['paid'] > 0 && ($r['charged'] - $r['paid'] > $r['rent'] || (int) date('j') > (int) $r['due_day']));
$recent = db()->query('SELECT p.*, t.name, t.unit FROM payments p JOIN tenants t ON t.id=p.tenant_id ORDER BY paid_on DESC, p.id DESC LIMIT 6')->fetchAll();
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>RentRoll · Rent & Tenant Manager</title><link rel="stylesheet" href="style.css"></head>
<body>
<div class="wrap">
  <header><div class="logo">R</div><div><h1>RentRoll</h1><p>Green Park Residency · <?= date('F Y') ?></p></div>
    <button class="btn ghost" onclick="document.getElementById('nt').showModal()">+ Tenant</button></header>
  <?php if ($msg): ?><div class="ok"><?= e($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="err"><?= e($err) ?></div><?php endif; ?>

  <section class="kpis">
    <div class="card"><small>Collected this month</small><b><?= inr($collected) ?></b><div class="bar"><i style="width:<?= $expected ? min(100, round($collected / $expected * 100)) : 0 ?>%"></i></div><small><?= $expected ? round($collected / $expected * 100) : 0 ?>% of <?= inr($expected) ?></small></div>
    <div class="card"><small>Total outstanding</small><b class="red"><?= inr($outstanding) ?></b></div>
    <div class="card"><small>Overdue tenants</small><b><?= count($overdue) ?> / <?= count($rows) ?></b></div>
    <div class="card"><small>Deposits held</small><b><?= inr(array_sum(array_column($rows, 'deposit'))) ?></b></div>
  </section>

  <div class="card">
    <h2>Tenants</h2>
    <table>
      <tr><th>Unit</th><th>Tenant</th><th class="r">Rent</th><th class="r">Balance</th><th>Last paid</th><th></th></tr>
      <?php foreach ($rows as $r): $bal = $r['charged'] - $r['paid']; ?>
        <tr>
          <td><b><?= e($r['unit']) ?></b></td>
          <td><?= e($r['name']) ?><br><small class="muted"><?= e($r['phone']) ?> · due on <?= nth((int) $r['due_day']) ?></small></td>
          <td class="r"><?= inr($r['rent']) ?></td>
          <td class="r"><span class="pill <?= $bal > 0 ? ($bal > $r['rent'] ? 'bad' : 'warn') : 'good' ?>"><?= $bal > 0 ? inr($bal) . ' due' : ($bal < 0 ? inr(-$bal) . ' advance' : 'Paid') ?></span></td>
          <td><?= $r['last_paid'] ? date('d M', strtotime($r['last_paid'])) : '—' ?></td>
          <td class="r actions">
            <button class="btn sm" onclick='pay(<?= json_encode(['id' => $r['id'], 'name' => $r['name'], 'amt' => max($bal, 0) ?: $r['rent']]) ?>)'>Record payment</button>
            <?php if ($bal > 0): ?><a class="btn sm wa" target="_blank" href="<?= e(reminder_link($r)) ?>">WhatsApp reminder</a><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>

  <div class="card">
    <h2>Recent payments</h2>
    <table><?php foreach ($recent as $p): ?><tr><td><?= date('d M Y', strtotime($p['paid_on'])) ?></td><td><?= e($p['name']) ?> · <?= e($p['unit']) ?></td><td><?= e($p['method']) ?></td><td class="r"><b><?= inr($p['amount']) ?></b></td></tr><?php endforeach; ?></table>
  </div>
</div>

<dialog id="pd"><form method="post">
  <h3 id="pt">Record payment</h3>
  <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="pay"><input type="hidden" name="tenant" id="ptid">
  <label>Amount (₹)<input name="amount" id="pamt" type="number" min="1" required></label>
  <label>Method<select name="method"><option>UPI</option><option>Cash</option><option>Bank transfer</option><option>Cheque</option></select></label>
  <label>Date<input name="date" type="date" value="<?= date('Y-m-d') ?>" required></label>
  <label>Note<input name="note" placeholder="Optional"></label>
  <div class="row"><button type="button" class="btn ghost" onclick="this.closest('dialog').close()">Cancel</button><button class="btn">Save payment</button></div>
</form></dialog>

<dialog id="nt"><form method="post">
  <h3>New tenant</h3>
  <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="action" value="tenant">
  <label>Name<input name="name" required></label><label>Phone<input name="phone" required></label><label>Unit<input name="unit" placeholder="Flat 3B" required></label>
  <div class="row"><label>Monthly rent<input name="rent" type="number" min="1" required></label><label>Deposit<input name="deposit" type="number" min="0" value="0"></label><label>Due day<input name="due_day" type="number" min="1" max="28" value="5"></label></div>
  <div class="row"><button type="button" class="btn ghost" onclick="this.closest('dialog').close()">Cancel</button><button class="btn">Add tenant</button></div>
</form></dialog>
<script>
function pay(t) { document.getElementById('pt').textContent = 'Record payment · ' + t.name; document.getElementById('ptid').value = t.id; document.getElementById('pamt').value = t.amt; document.getElementById('pd').showModal(); }
</script>
</body>
</html>
