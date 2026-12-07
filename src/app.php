<?php
declare(strict_types=1);

/* RentRoll core: schema, monthly rent generation, payments and dues. */

function db(): PDO
{
    static $pdo;
    if ($pdo) return $pdo;
    $path = __DIR__ . '/../data/rentroll.sqlite';
    if (!is_dir(dirname($path))) mkdir(dirname($path), 0775, true);
    $fresh = !file_exists($path);
    $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    if ($fresh) {
        $pdo->exec("
            CREATE TABLE tenants (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, phone TEXT NOT NULL, unit TEXT NOT NULL,
                rent INTEGER NOT NULL, deposit INTEGER NOT NULL DEFAULT 0, due_day INTEGER NOT NULL DEFAULT 5, moved_in TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1);
            CREATE TABLE charges (id INTEGER PRIMARY KEY AUTOINCREMENT, tenant_id INTEGER NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
                month TEXT NOT NULL, amount INTEGER NOT NULL, UNIQUE (tenant_id, month));
            CREATE TABLE payments (id INTEGER PRIMARY KEY AUTOINCREMENT, tenant_id INTEGER NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
                amount INTEGER NOT NULL, method TEXT NOT NULL, paid_on TEXT NOT NULL, note TEXT);
        ");
        $t = $pdo->prepare('INSERT INTO tenants (name, phone, unit, rent, deposit, due_day, moved_in) VALUES (?,?,?,?,?,?,?)');
        $start = date('Y-m-01', strtotime('-3 months'));
        foreach ([['Sourav Dey', '9830011111', 'Flat 1A', 12000, 24000, 5], ['Megha Jain', '9830022222', 'Flat 1B', 11000, 22000, 5],
                  ['Imran Ali', '9830033333', 'Flat 2A', 14500, 29000, 7], ['Tanya Roy', '9830044444', 'Shop G1', 18000, 54000, 1],
                  ['Kunal Shah', '9830055555', 'PG Room 3', 6500, 6500, 10]] as $r) $t->execute([...$r, $start]);
        generate_charges();
        $p = $pdo->prepare('INSERT INTO payments (tenant_id, amount, method, paid_on) VALUES (?,?,?,?)');
        for ($m = 3; $m >= 1; $m--) foreach ([1 => 12000, 2 => 11000, 3 => 14500, 4 => 18000, 5 => 6500] as $id => $amt) {
            if ($id === 3 && $m === 1) $amt = 7000;          // part payment
            if ($id === 5 && $m <= 2) continue;              // two months unpaid
            $p->execute([$id, $amt, $id % 2 ? 'UPI' : 'Bank transfer', date('Y-m-06', strtotime("-$m months"))]);
        }
        $p->execute([2, 11000, 'UPI', date('Y-m-03')]);
    }
    return $pdo;
}

/** Creates one rent charge per active tenant for every month since move-in (idempotent). */
function generate_charges(): void
{
    $pdo = db();
    $ins = $pdo->prepare('INSERT OR IGNORE INTO charges (tenant_id, month, amount) VALUES (?,?,?)');
    foreach ($pdo->query('SELECT * FROM tenants WHERE active=1')->fetchAll() as $t) {
        for ($m = strtotime($t['moved_in']); $m <= strtotime(date('Y-m-01')); $m = strtotime('+1 month', $m)) {
            $ins->execute([$t['id'], date('Y-m', $m), $t['rent']]);
        }
    }
}

/** Balance per tenant = all charges - all payments. Positive means the tenant owes money. */
function ledger(): array
{
    return db()->query("
        SELECT t.*, COALESCE((SELECT SUM(amount) FROM charges c WHERE c.tenant_id=t.id),0) charged,
               COALESCE((SELECT SUM(amount) FROM payments p WHERE p.tenant_id=t.id),0) paid,
               (SELECT MAX(paid_on) FROM payments p WHERE p.tenant_id=t.id) last_paid
        FROM tenants t WHERE active=1 ORDER BY unit")->fetchAll();
}

function add_payment(int $tenantId, int $amount, string $method, string $date, string $note): void
{
    if ($amount <= 0) throw new InvalidArgumentException('Amount must be more than zero.');
    if (!in_array($method, ['Cash', 'UPI', 'Bank transfer', 'Cheque'], true)) throw new InvalidArgumentException('Unknown payment method.');
    db()->prepare('INSERT INTO payments (tenant_id, amount, method, paid_on, note) VALUES (?,?,?,?,?)')->execute([$tenantId, $amount, $method, $date, trim($note)]);
}

function add_tenant(array $in): void
{
    $name = trim($in['name'] ?? ''); $phone = preg_replace('/\D/', '', $in['phone'] ?? ''); $rent = (int) ($in['rent'] ?? 0);
    if ($name === '' || strlen($phone) < 10 || $rent <= 0 || trim($in['unit'] ?? '') === '') throw new InvalidArgumentException('Name, 10-digit phone, unit and rent are required.');
    db()->prepare('INSERT INTO tenants (name, phone, unit, rent, deposit, due_day, moved_in) VALUES (?,?,?,?,?,?,?)')
        ->execute([$name, $phone, trim($in['unit']), $rent, (int) ($in['deposit'] ?? 0), max(1, min(28, (int) ($in['due_day'] ?? 5))), date('Y-m-01')]);
    generate_charges();
}

function reminder_link(array $t): string
{
    $due = $t['charged'] - $t['paid'];
    $msg = "Hello {$t['name']}, a gentle reminder that rent of " . inr($due) . " is pending for {$t['unit']}. Please pay by the " . nth((int) $t['due_day']) . ". Thank you!";
    return 'https://wa.me/91' . substr($t['phone'], -10) . '?text=' . rawurlencode($msg);
}

function e(?string $v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function inr(float $v): string
{
    $n = (string) round(abs($v));
    $last3 = substr($n, -3);
    $rest = substr($n, 0, -3);
    $grouped = $rest === '' ? $last3 : preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) . ',' . $last3;
    return ($v < 0 ? '-' : '') . '₹' . $grouped; // Indian grouping: 1,35,500
}
function nth(int $n): string { return $n . (in_array($n % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th')); }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function check_csrf(): void { if (!hash_equals(csrf(), $_POST['_csrf'] ?? '')) { http_response_code(419); exit('Session expired, please reload.'); } }
