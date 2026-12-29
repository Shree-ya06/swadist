<?php
$pageTitle = 'Kitchen & Inventory';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$invCats = ['Grains & Rice','Dairy & Paneer','Vegetables & Fresh','Spices & Oils','Meat & Poultry','Packing & Disposables','Beverages'];
$invUnits = ['kg','litre','pcs','box','pack'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) { flash('error', 'Session expired. Please refresh.'); header('Location: inventory.php'); exit; }
    $act = $_POST['action'] ?? '';

    if ($act === 'add_supplier') {
        $name = preg_replace('/\s+/u', ' ', trim($_POST['name'] ?? ''));
        $cp   = preg_replace('/\s+/u', ' ', trim($_POST['contact_person'] ?? ''));
        $ph   = preg_replace('/\D/', '', $_POST['phone'] ?? '');
        $em   = trim($_POST['email'] ?? '');
        $addr = trim($_POST['address'] ?? '');

        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            flash('error', 'Supplier name must be 2–120 characters.');
        } elseif (!preg_match('/^[6-9]\d{9}$/', $ph)) {
            flash('error', 'Supplier phone must be a valid 10-digit Indian mobile number.');
        } elseif ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Please enter a valid supplier email address.');
        } else {
            $st = $conn->prepare("INSERT INTO suppliers (name, contact_person, phone, email, address) VALUES (?,?,?,?,?)");
            $st->bind_param('sssss', $name, $cp, $ph, $em, $addr);
            $st->execute(); $st->close();
            flash('success', "Supplier '$name' added.");
        }
    } elseif ($act === 'add_item') {
        $name = preg_replace('/\s+/u', ' ', trim($_POST['name'] ?? ''));
        $cat  = $_POST['category'] ?? 'Grains & Rice';
        $unit = $_POST['unit'] ?? 'kg';
        $qty  = (float)($_POST['current_qty'] ?? 0);
        $minQ = (float)($_POST['min_stock_qty'] ?? 10);
        $cost = (float)($_POST['unit_cost'] ?? 0);
        $supId = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null;

        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            flash('error', 'Ingredient name must be 2–120 characters.');
        } elseif (!in_array($cat, $invCats) || !in_array($unit, $invUnits)) {
            flash('error', 'Select a valid category and unit.');
        } elseif ($qty < 0 || $minQ < 0 || $cost < 0) {
            flash('error', 'Stock quantities and unit cost cannot be negative.');
        } else {
            $st = $conn->prepare("INSERT INTO inventory_items (name, category, unit, current_qty, min_stock_qty, unit_cost, supplier_id) VALUES (?,?,?,?,?,?,?)");
            $st->bind_param('sssdddi', $name, $cat, $unit, $qty, $minQ, $cost, $supId);
            $st->execute(); $st->close();
            flash('success', "Ingredient '$name' added to inventory.");
        }
    } elseif ($act === 'record_purchase') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $supId  = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null;
        $qtyAdd = (float)($_POST['qty_added'] ?? 0);
        $uCost  = (float)($_POST['unit_cost'] ?? 0);
        $pDate  = trim($_POST['purchase_date'] ?? date('Y-m-d'));
        $note   = trim($_POST['note'] ?? '');

        if ($itemId <= 0 || $qtyAdd <= 0 || $uCost < 0) {
            flash('error', 'Purchase quantity must be greater than 0 and cost cannot be negative.');
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $pDate) || !strtotime($pDate)) {
            flash('error', 'Enter a valid purchase date.');
        } else {
            $tot = round($qtyAdd * $uCost, 2);
            $conn->begin_transaction();
            try {
                $st = $conn->prepare("INSERT INTO inventory_purchases (item_id, supplier_id, qty_added, unit_cost, total_cost, purchase_date, note) VALUES (?,?,?,?,?,?,?)");
                $st->bind_param('iidddss', $itemId, $supId, $qtyAdd, $uCost, $tot, $pDate, $note);
                $st->execute(); $st->close();

                $u = $conn->prepare("UPDATE inventory_items SET current_qty = current_qty + ?, unit_cost = IF(? > 0, ?, unit_cost) WHERE id = ?");
                $u->bind_param('dddi', $qtyAdd, $uCost, $uCost, $itemId);
                $u->execute(); $u->close();
                $conn->commit();
                flash('success', "Stock updated (+$qtyAdd) and purchase record saved.");
            } catch (Throwable $e) {
                $conn->rollback();
                flash('error', 'Could not record purchase.');
            }
        }
    } elseif ($act === 'use_stock') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $qtyUse = (float)($_POST['qty_used'] ?? 0);
        if ($itemId <= 0 || $qtyUse <= 0) {
            flash('error', 'Usage quantity must be greater than 0.');
        } else {
            $curRow = $conn->query("SELECT name, current_qty FROM inventory_items WHERE id=$itemId")->fetch_assoc();
            if (!$curRow) {
                flash('error', 'Ingredient not found.');
            } elseif ((float)$curRow['current_qty'] < $qtyUse) {
                flash('error', 'Insufficient stock for ' . $curRow['name'] . ' (available: ' . $curRow['current_qty'] . '). Stock cannot go negative.');
            } else {
                $u = $conn->prepare("UPDATE inventory_items SET current_qty = current_qty - ? WHERE id = ? AND current_qty >= ?");
                $u->bind_param('ddd', $qtyUse, $itemId, $qtyUse);
                $u->execute(); $u->close();
                flash('success', "Deducted $qtyUse from {$curRow['name']}.");
            }
        }
    }
    header('Location: inventory.php'); exit;
}

$suppliers = [];
$sr = $conn->query("SELECT * FROM suppliers ORDER BY name");
if ($sr) while ($row = $sr->fetch_assoc()) $suppliers[] = $row;

$items = [];
$lowStock = [];
$ir = $conn->query("SELECT i.*, s.name AS supplier_name FROM inventory_items i LEFT JOIN suppliers s ON i.supplier_id=s.id ORDER BY (i.current_qty <= i.min_stock_qty) DESC, i.category, i.name");
if ($ir) while ($row = $ir->fetch_assoc()) {
    $items[] = $row;
    if ((float)$row['current_qty'] <= (float)$row['min_stock_qty']) $lowStock[] = $row;
}

$purchases = [];
$pr = $conn->query("SELECT p.*, i.name AS item_name, i.unit, s.name AS supplier_name FROM inventory_purchases p JOIN inventory_items i ON p.item_id=i.id LEFT JOIN suppliers s ON p.supplier_id=s.id ORDER BY p.purchase_date DESC, p.id DESC LIMIT 12");
if ($pr) while ($row = $pr->fetch_assoc()) $purchases[] = $row;

/* Ingredient requirement calculation for upcoming active events (next 7 days) */
$upGuests = (int)($conn->query("SELECT COALESCE(SUM(guest_count),0) g FROM bookings WHERE status<>'Cancelled' AND status<>'Completed' AND event_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)")->fetch_assoc()['g'] ?? 0);
$upEvents = (int)($conn->query("SELECT COUNT(*) c FROM bookings WHERE status<>'Cancelled' AND status<>'Completed' AND event_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)")->fetch_assoc()['c'] ?? 0);

$reqFormula = [
    ['Basmati / Catering Rice', round($upGuests * 0.14, 1), 'kg', 'Grains & Rice'],
    ['Cooking Oil & Ghee',      round($upGuests * 0.035, 1), 'litre', 'Spices & Oils'],
    ['Paneer / Fresh Produce',  round($upGuests * 0.18, 1), 'kg', 'Dairy & Paneer'],
    ['Disposable Plates & Pack', (int)ceil($upGuests * 1.15), 'pcs', 'Packing & Disposables'],
];

require_once __DIR__ . '/includes_header.php';
$s = flash('success'); $e = flash('error');
?>
<?php if ($s): ?><div class="alert alert-success border-0 shadow-sm"><?= htmlspecialchars($s) ?></div><?php endif; ?>
<?php if ($e): ?><div class="alert alert-danger border-0 shadow-sm"><?= htmlspecialchars($e) ?></div><?php endif; ?>

<?php if (!empty($lowStock)): ?>
<div class="alert alert-warning border-0 shadow-sm mb-4">
  <strong><i class="bi bi-exclamation-triangle-fill me-2"></i>Low-Stock Alerts (<?= count($lowStock) ?> item<?= count($lowStock) === 1 ? '' : 's' ?>):</strong>
  <?php foreach ($lowStock as $ls): ?>
    <span class="badge text-bg-danger ms-1"><?= htmlspecialchars($ls['name']) ?>: <?= $ls['current_qty'] ?> <?= htmlspecialchars($ls['unit']) ?></span>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-6 col-md-3"><div class="stat-card py-3"><div class="stat-value"><?= count($items) ?></div><div class="stat-label">Tracked Ingredients</div></div></div>
  <div class="col-6 col-md-3"><div class="stat-card py-3"><div class="stat-value text-danger"><?= count($lowStock) ?></div><div class="stat-label">Low-Stock Alerts</div></div></div>
  <div class="col-6 col-md-3"><div class="stat-card py-3"><div class="stat-value"><?= count($suppliers) ?></div><div class="stat-label">Active Suppliers</div></div></div>
  <div class="col-6 col-md-3"><div class="stat-card py-3"><div class="stat-value"><?= number_format($upGuests) ?></div><div class="stat-label">Next 7d Guests (<?= $upEvents ?> events)</div></div></div>
</div>

<!-- Ingredient Requirement Calculator -->
<div class="table-card mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h6 class="mb-0"><i class="bi bi-calculator me-2"></i>Upcoming 7-Day Kitchen Requirement Estimate (<?= $upEvents ?> events · <?= number_format($upGuests) ?> guests)</h6>
    <span class="small muted">Auto-calculated from confirmed/active guest counts</span>
  </div>
  <div class="row g-3">
    <?php foreach ($reqFormula as [$rName, $rQty, $rUnit, $rCat]):
      $avail = 0;
      foreach ($items as $it) { if ($it['category'] === $rCat) $avail += (float)$it['current_qty']; }
      $ok = ($rQty <= 0 || $avail >= $rQty);
    ?>
    <div class="col-6 col-lg-3">
      <div class="p-3 rounded-3 border bg-light h-100">
        <div class="small fw-bold"><?= htmlspecialchars($rName) ?></div>
        <div class="fs-5 fw-bold mt-1"><?= number_format($rQty, $rUnit === 'pcs' ? 0 : 1) ?> <span class="small fw-normal muted"><?= $rUnit ?></span></div>
        <div class="small mt-1">
          Stock: <strong><?= number_format($avail, 1) ?> <?= $rUnit ?></strong>
          <span class="badge ms-1 <?= $ok ? 'text-bg-success' : 'text-bg-danger' ?>"><?= $ok ? 'Sufficient' : 'Shortfall' ?></span>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="row g-4 mb-4">
  <!-- Record Purchase / Stock In -->
  <div class="col-lg-4">
    <div class="table-card h-100">
      <h6 class="mb-3"><i class="bi bi-bag-plus me-2"></i>Record Purchase / Stock In</h6>
      <form method="POST" class="row g-2" data-validate="inline" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="record_purchase">
        <div class="col-12">
          <label class="small fw-semibold">Ingredient *</label>
          <select name="item_id" class="form-select form-select-sm" required>
            <option value="">— Select Ingredient —</option>
            <?php foreach ($items as $it): ?>
              <option value="<?= (int)$it['id'] ?>"><?= htmlspecialchars($it['name']) ?> (<?= $it['current_qty'] ?> <?= $it['unit'] ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6">
          <label class="small fw-semibold">Qty Added *</label>
          <input type="number" step="0.01" min="0.01" name="qty_added" data-rules="required|num:0.01:100000" class="form-control form-control-sm" required>
        </div>
        <div class="col-6">
          <label class="small fw-semibold">Unit Cost (₹)</label>
          <input type="number" step="0.01" min="0" name="unit_cost" class="form-control form-control-sm" value="0">
        </div>
        <div class="col-6">
          <label class="small fw-semibold">Supplier</label>
          <select name="supplier_id" class="form-select form-select-sm">
            <option value="">— Optional —</option>
            <?php foreach ($suppliers as $sp): ?><option value="<?= (int)$sp['id'] ?>"><?= htmlspecialchars($sp['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-6">
          <label class="small fw-semibold">Purchase Date *</label>
          <input type="date" name="purchase_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="col-12">
          <input type="text" name="note" class="form-control form-control-sm" maxlength="255" placeholder="Bill / note (optional)">
        </div>
        <div class="col-12"><button class="btn btn-sm btn-cf-primary w-100">Add Stock &amp; Save Purchase</button></div>
      </form>
    </div>
  </div>

  <!-- Add Ingredient -->
  <div class="col-lg-4">
    <div class="table-card h-100">
      <h6 class="mb-3"><i class="bi bi-plus-circle me-2"></i>Add New Ingredient</h6>
      <form method="POST" class="row g-2" data-validate="inline" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="add_item">
        <div class="col-12"><input type="text" name="name" data-rules="required|min:2|max:120" class="form-control form-control-sm" placeholder="Ingredient name (e.g. Basmati Rice)" required></div>
        <div class="col-7">
          <select name="category" class="form-select form-select-sm"><?php foreach ($invCats as $c): ?><option><?= $c ?></option><?php endforeach; ?></select>
        </div>
        <div class="col-5">
          <select name="unit" class="form-select form-select-sm"><?php foreach ($invUnits as $u): ?><option><?= $u ?></option><?php endforeach; ?></select>
        </div>
        <div class="col-4"><label class="small muted">Stock</label><input type="number" step="0.01" min="0" name="current_qty" class="form-control form-control-sm" value="0" required></div>
        <div class="col-4"><label class="small muted">Min Alert</label><input type="number" step="0.01" min="0" name="min_stock_qty" class="form-control form-control-sm" value="10" required></div>
        <div class="col-4"><label class="small muted">₹ / Unit</label><input type="number" step="0.01" min="0" name="unit_cost" class="form-control form-control-sm" value="0"></div>
        <div class="col-12">
          <select name="supplier_id" class="form-select form-select-sm">
            <option value="">— Default Supplier (Optional) —</option>
            <?php foreach ($suppliers as $sp): ?><option value="<?= (int)$sp['id'] ?>"><?= htmlspecialchars($sp['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-12"><button class="btn btn-sm btn-outline-dark w-100">Save Ingredient</button></div>
      </form>
    </div>
  </div>

  <!-- Add Supplier -->
  <div class="col-lg-4">
    <div class="table-card h-100">
      <h6 class="mb-3"><i class="bi bi-shop me-2"></i>Add Supplier</h6>
      <form method="POST" class="row g-2" data-validate="inline" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="add_supplier">
        <div class="col-12"><input type="text" name="name" data-rules="required|min:2|max:120" class="form-control form-control-sm" placeholder="Supplier / Firm Name *" required></div>
        <div class="col-6"><input type="text" name="contact_person" class="form-control form-control-sm" placeholder="Contact Person"></div>
        <div class="col-6"><input type="text" name="phone" data-rules="required|phone" maxlength="10" class="form-control form-control-sm" placeholder="10-digit Mobile *" required></div>
        <div class="col-12"><input type="email" name="email" data-rules="email" class="form-control form-control-sm" placeholder="Email (optional)"></div>
        <div class="col-12"><input type="text" name="address" class="form-control form-control-sm" placeholder="City / Market address"></div>
        <div class="col-12"><button class="btn btn-sm btn-outline-dark w-100">Add Supplier</button></div>
      </form>
    </div>
  </div>
</div>

<!-- Stock Table -->
<div class="table-card mb-4">
  <h6 class="mb-3">Current Kitchen Stock</h6>
  <div class="table-responsive">
    <table class="table table-sm align-middle">
      <thead><tr><th>Ingredient</th><th>Category</th><th>Available</th><th>Min Alert</th><th>Unit Cost</th><th>Supplier</th><th>Deduct Kitchen Usage</th></tr></thead>
      <tbody>
        <?php if (empty($items)): ?>
          <tr><td colspan="7" class="text-center py-4 muted">No ingredients added yet. Use "Add New Ingredient" above to start tracking kitchen stock.</td></tr>
        <?php endif; ?>
        <?php foreach ($items as $it): $isLow = ((float)$it['current_qty'] <= (float)$it['min_stock_qty']); ?>
        <tr>
          <td><strong><?= htmlspecialchars($it['name']) ?></strong> <?= $isLow ? '<span class="badge text-bg-danger ms-1">Low</span>' : '' ?></td>
          <td class="small muted"><?= htmlspecialchars($it['category']) ?></td>
          <td class="fw-bold <?= $isLow ? 'text-danger' : 'text-success' ?>"><?= number_format((float)$it['current_qty'], 2) ?> <?= htmlspecialchars($it['unit']) ?></td>
          <td class="small muted"><?= number_format((float)$it['min_stock_qty'], 2) ?> <?= htmlspecialchars($it['unit']) ?></td>
          <td class="small">₹<?= number_format((float)$it['unit_cost'], 2) ?></td>
          <td class="small"><?= htmlspecialchars($it['supplier_name'] ?: '—') ?></td>
          <td>
            <form method="POST" class="d-flex gap-1" style="max-width:190px;">
              <?= csrf_field() ?><input type="hidden" name="action" value="use_stock"><input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
              <input type="number" step="0.01" min="0.01" max="<?= (float)$it['current_qty'] ?>" name="qty_used" class="form-control form-control-sm" placeholder="Qty" required>
              <button class="btn btn-sm btn-outline-danger" style="white-space:nowrap;">Use</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Recent Purchases -->
<div class="table-card">
  <h6 class="mb-3">Recent Purchase Records</h6>
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
      <thead><tr><th>Date</th><th>Ingredient</th><th>Supplier</th><th>Qty Added</th><th>Total Cost</th><th>Note</th></tr></thead>
      <tbody>
        <?php if (empty($purchases)): ?>
          <tr><td colspan="6" class="text-center py-3 muted">No purchase records yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($purchases as $p): ?>
        <tr>
          <td class="small"><?= date('d M Y', strtotime($p['purchase_date'])) ?></td>
          <td><strong><?= htmlspecialchars($p['item_name']) ?></strong></td>
          <td class="small"><?= htmlspecialchars($p['supplier_name'] ?: '—') ?></td>
          <td class="text-success fw-semibold">+<?= number_format((float)$p['qty_added'], 2) ?> <?= htmlspecialchars($p['unit']) ?></td>
          <td class="fw-semibold">₹<?= number_format((float)$p['total_cost'], 2) ?></td>
          <td class="small muted"><?= htmlspecialchars($p['note'] ?: '—') ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require_once __DIR__ . '/includes_footer.php'; ?>
