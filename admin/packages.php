<?php
$pageTitle = 'Packages';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

// CREATE / UPDATE
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) { flash('error', 'Session expired. Please refresh.'); header('Location: packages.php'); exit; }
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price = (float)($_POST['price_per_guest'] ?? 0);
    $badge = trim($_POST['badge'] ?? '');
    $features = trim($_POST['features'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $id = (int)($_POST['id'] ?? 0);

    if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
        flash('error', 'Package name must be between 2 and 80 characters.');
    } elseif ($price < 1 || $price > 50000) {
        flash('error', 'Price per guest must be between ₹1 and ₹50,000.');
    } elseif (mb_strlen($description) > 300) {
        flash('error', 'Description must be under 300 characters.');
    } elseif (mb_strlen($badge) > 50) {
        flash('error', 'Badge label must be under 50 characters.');
    } elseif (mb_strlen($features) > 500) {
        flash('error', 'Features list must be under 500 characters.');
    } else {
        $badgeVal = $badge === '' ? null : $badge;
        $featVal  = $features === '' ? null : $features;
        if ($id > 0) {
            $stmt = $conn->prepare("UPDATE packages SET name=?, description=?, price_per_guest=?, features=?, badge=?, is_active=? WHERE id=?");
            $stmt->bind_param('ssdssii', $name, $description, $price, $featVal, $badgeVal, $is_active, $id);
            $stmt->execute();
            flash('success', 'Package updated successfully.');
        } else {
            $stmt = $conn->prepare("INSERT INTO packages (name, description, price_per_guest, features, badge, is_active) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('ssdssi', $name, $description, $price, $featVal, $badgeVal, $is_active);
            $stmt->execute();
            flash('success', 'Package added successfully.');
        }
    }
    header('Location: packages.php');
    exit;
}

// DELETE
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $chk = $conn->query("SELECT COUNT(*) c FROM bookings WHERE package_id=$id")->fetch_assoc()['c'];
    if ($chk > 0) {
        flash('error', 'Cannot delete this package because existing bookings use it. Uncheck "Active" to hide it instead.');
    } else {
        $stmt = $conn->prepare("DELETE FROM packages WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        flash('success', 'Package deleted.');
    }
    header('Location: packages.php');
    exit;
}

$editPackage = null;
if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM packages WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $editPackage = $stmt->get_result()->fetch_assoc();
}

require_once __DIR__ . '/includes_header.php';

$packages = $conn->query("SELECT * FROM packages ORDER BY created_at DESC");
$success = flash('success');
$errMsg  = flash('error');
?>

<?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
<?php if ($errMsg): ?><div class="alert alert-danger"><?= htmlspecialchars($errMsg) ?></div><?php endif; ?>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="table-card">
      <h6 class="mb-3"><?= $editPackage ? 'Edit Package' : 'Add New Package' ?></h6>
      <form method="POST" data-validate="inline" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $editPackage['id'] ?? '' ?>">
        <div class="mb-3">
          <label>Package Name</label>
          <input type="text" name="name" data-rules="required|min:2|max:80" class="form-control" value="<?= htmlspecialchars($editPackage['name'] ?? '') ?>" required>
        </div>
        <div class="mb-3">
          <label>Description</label>
          <textarea name="description" data-rules="max:300" class="form-control" rows="3"><?= htmlspecialchars($editPackage['description'] ?? '') ?></textarea>
        </div>
        <div class="mb-3">
          <label>Price per Guest (₹)</label>
          <input type="number" step="0.01" name="price_per_guest" data-rules="required|num|minv:1" class="form-control" value="<?= $editPackage['price_per_guest'] ?? '' ?>" required>
        </div>
        <div class="mb-3">
          <label>Badge Label <span class="muted small">(optional)</span></label>
          <input type="text" name="badge" data-rules="max:50" class="form-control" placeholder="e.g. Popular, Best Value, Premium" value="<?= htmlspecialchars($editPackage['badge'] ?? '') ?>">
        </div>
        <div class="mb-3">
          <label>Features <span class="muted small">(separate with |)</span></label>
          <textarea name="features" data-rules="max:500" class="form-control" rows="2" placeholder="Welcome Drinks|2 Starters|4 Main Course"><?= htmlspecialchars($editPackage['features'] ?? '') ?></textarea>
        </div>
        <div class="form-check mb-3">
          <input type="checkbox" class="form-check-input" name="is_active" id="is_active" <?= (!isset($editPackage) || $editPackage['is_active']) ? 'checked' : '' ?>>
          <label class="form-check-label" for="is_active">Active (visible to customers)</label>
        </div>
        <button type="submit" class="btn btn-cf-primary w-100"><?= $editPackage ? 'Update Package' : 'Add Package' ?></button>
        <?php if ($editPackage): ?><a href="packages.php" class="btn btn-outline-secondary w-100 mt-2">Cancel</a><?php endif; ?>
      </form>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="table-card">
      <h6 class="mb-3">All Packages</h6>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr><th>Name</th><th>Price/Guest</th><th>Status</th><th>Actions</th></tr></thead>
          <tbody>
          <?php while ($p = $packages->fetch_assoc()): ?>
            <tr>
              <td><?= htmlspecialchars($p['name']) ?></td>
              <td><?= rupee($p['price_per_guest']) ?></td>
              <td><?= $p['is_active'] ? '<span class="badge-confirmed">Active</span>' : '<span class="badge-cancelled">Inactive</span>' ?></td>
              <td>
                <a href="packages.php?edit=<?= $p['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                <a href="packages.php?delete=<?= $p['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this package?');"><i class="bi bi-trash"></i></a>
              </td>
            </tr>
          <?php endwhile; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes_footer.php'; ?>
