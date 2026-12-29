<?php
$pageTitle = 'Menu Items';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$categories = ['Starter','Main Course','Dessert','Beverage','Live Counter'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) { flash('error', 'Session expired. Please refresh.'); header('Location: menu_items.php'); exit; }
    $name = trim($_POST['name'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $image_url = trim($_POST['image_url'] ?? '');
    $price = (float)($_POST['price'] ?? 0);
    $is_veg = isset($_POST['is_veg']) ? 1 : 0;
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $id = (int)($_POST['id'] ?? 0);

    $badImg = ($image_url !== '' && !preg_match('#^(https?://|assets/)#i', $image_url));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        flash('error', 'Dish name must be between 2 and 100 characters.');
    } elseif (!in_array($category, $categories)) {
        flash('error', 'Please select a valid menu category.');
    } elseif ($price < 1 || $price > 10000) {
        flash('error', 'Dish price must be between ₹1 and ₹10,000.');
    } elseif (mb_strlen($description) > 200) {
        flash('error', 'Description must be under 200 characters.');
    } elseif ($badImg) {
        flash('error', 'Image path must start with assets/ or https://.');
    } else {
        $imgVal = $image_url === '' ? null : $image_url;
        if ($id > 0) {
            $stmt = $conn->prepare("UPDATE menu_items SET name=?, category=?, description=?, price=?, image_url=?, is_veg=?, is_active=? WHERE id=?");
            $stmt->bind_param('sssdsiii', $name, $category, $description, $price, $imgVal, $is_veg, $is_active, $id);
        } else {
            $stmt = $conn->prepare("INSERT INTO menu_items (name, category, description, price, image_url, is_veg, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('sssdsii', $name, $category, $description, $price, $imgVal, $is_veg, $is_active);
        }
        $stmt->execute();
        flash('success', $id > 0 ? 'Menu item updated.' : 'Menu item added.');
    }
    header('Location: menu_items.php');
    exit;
}

if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $chk = $conn->query("SELECT COUNT(*) c FROM booking_menu_items WHERE menu_item_id=$id")->fetch_assoc()['c'];
    if ($chk > 0) {
        flash('error', 'Cannot delete this dish because it is part of existing bookings. Uncheck "Active" to hide it instead.');
    } else {
        $stmt = $conn->prepare("DELETE FROM menu_items WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        flash('success', 'Menu item deleted.');
    }
    header('Location: menu_items.php');
    exit;
}

$editItem = null;
if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM menu_items WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $editItem = $stmt->get_result()->fetch_assoc();
}

require_once __DIR__ . '/includes_header.php';
$items = $conn->query("SELECT * FROM menu_items ORDER BY category, name");
$success = flash('success');
$errMsg  = flash('error');
?>

<?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
<?php if ($errMsg): ?><div class="alert alert-danger"><?= htmlspecialchars($errMsg) ?></div><?php endif; ?>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="table-card">
      <h6 class="mb-3"><?= $editItem ? 'Edit Dish' : 'Add New Dish' ?></h6>
      <form method="POST" data-validate="inline" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $editItem['id'] ?? '' ?>">
        <div class="mb-3">
          <label>Dish Name</label>
          <input type="text" name="name" data-rules="required|min:2|max:100" class="form-control" value="<?= htmlspecialchars($editItem['name'] ?? '') ?>" required>
        </div>
        <div class="mb-3">
          <label>Category</label>
          <select name="category" data-rules="required" class="form-select" required>
            <?php foreach ($categories as $c): ?>
              <option <?= (isset($editItem) && $editItem['category'] === $c) ? 'selected' : '' ?>><?= $c ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-3">
          <label>Description</label>
          <input type="text" name="description" data-rules="max:200" class="form-control" value="<?= htmlspecialchars($editItem['description'] ?? '') ?>">
        </div>
        <div class="mb-3">
          <label>Image URL / Path <span class="muted small">(optional)</span></label>
          <input type="text" name="image_url" data-rules="max:500" class="form-control" placeholder="assets/img/dishes/..." value="<?= htmlspecialchars($editItem['image_url'] ?? '') ?>">
        </div>
        <div class="mb-3">
          <label>Price per Guest (₹)</label>
          <input type="number" step="0.01" name="price" data-rules="required|num|minv:1" class="form-control" value="<?= $editItem['price'] ?? '' ?>" required>
        </div>
        <div class="form-check mb-2">
          <input type="checkbox" class="form-check-input" name="is_veg" id="is_veg" <?= (!isset($editItem) || $editItem['is_veg']) ? 'checked' : '' ?>>
          <label class="form-check-label" for="is_veg">Vegetarian</label>
        </div>
        <div class="form-check mb-3">
          <input type="checkbox" class="form-check-input" name="is_active" id="is_active" <?= (!isset($editItem) || $editItem['is_active']) ? 'checked' : '' ?>>
          <label class="form-check-label" for="is_active">Active (visible to customers)</label>
        </div>
        <button type="submit" class="btn btn-cf-primary w-100"><?= $editItem ? 'Update Dish' : 'Add Dish' ?></button>
        <?php if ($editItem): ?><a href="menu_items.php" class="btn btn-outline-secondary w-100 mt-2">Cancel</a><?php endif; ?>
      </form>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="table-card">
      <h6 class="mb-3">All Menu Items</h6>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr><th>Dish</th><th>Category</th><th>Price</th><th>Type</th><th>Status</th><th>Actions</th></tr></thead>
          <tbody>
          <?php while ($i = $items->fetch_assoc()): ?>
            <tr>
              <td><?= htmlspecialchars($i['name']) ?></td>
              <td><?= htmlspecialchars($i['category']) ?></td>
              <td><?= rupee($i['price']) ?></td>
              <td><span class="<?= $i['is_veg'] ? 'veg-dot' : 'nonveg-dot' ?>"></span></td>
              <td><?= $i['is_active'] ? '<span class="badge-confirmed">Active</span>' : '<span class="badge-cancelled">Inactive</span>' ?></td>
              <td>
                <a href="menu_items.php?edit=<?= $i['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                <a href="menu_items.php?delete=<?= $i['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this dish?');"><i class="bi bi-trash"></i></a>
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
