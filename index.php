<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
$baseUrl = '';
$pageTitle = 'Home';

$menuItems = $conn->query("SELECT * FROM menu_items WHERE is_active = 1 ORDER BY category, name");
$grouped = [];
while ($row = $menuItems->fetch_assoc()) $grouped[$row['category']][] = $row;
$categories = array_keys($grouped);

$estPkgs = [];
$pkRes = $conn->query("SELECT id, name, description, price_per_guest, features, badge FROM packages WHERE is_active = 1 ORDER BY price_per_guest ASC");
while ($pr = $pkRes->fetch_assoc()) $estPkgs[] = $pr;

require_once __DIR__ . '/includes/header.php';
?>

<!-- ═══════════ HERO ═══════════ -->
<section class="hero">
  <span class="hero-orb o1"></span><span class="hero-orb o2"></span><span class="hero-orb o3"></span>
  <div class="container position-relative" style="z-index:1;">
    <div class="row align-items-center g-5">
      <div class="col-lg-6">
        <div class="hero-badge">
          <i class="bi bi-geo-alt-fill"></i> Live-tracked from kitchen to venue
        </div>
        <h1>Catering you can <em>follow</em> to your doorstep</h1>
        <div class="hero-typed">Perfect for <span id="swTyped" data-words='["Weddings","Office Lunches","Kitty Parties","Birthday Parties","Housewarmings","Festivals"]'>Weddings</span><i class="sw-caret"></i></div>
        <p>From office lunches and kitty parties to weddings and festivals, Swadista brings chef-crafted catering to your doorstep. Choose your occasion, build your menu, and leave the rest to us.</p>
        <div class="d-flex flex-wrap gap-3">
          <?php if (is_logged_in()): ?>
            <a href="booking.php" class="btn-hero-primary"><i class="bi bi-calendar-plus"></i> Book Your Event</a>
          <?php else: ?>
            <a href="register.php" class="btn-hero-primary"><i class="bi bi-arrow-right-circle"></i> Get Started Free</a>
          <?php endif; ?>
          <a href="#occasions" class="btn-hero-outline"><i class="bi bi-eye"></i> Explore Occasions</a>
        </div>

        <div class="d-flex gap-4 mt-5">
          <div>
            <div style="font-size:1.5rem;font-weight:800;color:#fff;font-family:Inter,sans-serif;"><span data-count="500" data-suffix="+">500+</span></div>
            <div style="font-size:0.78rem;color:rgba(255,255,255,0.6);font-weight:500;">Events Catered</div>
          </div>
          <div style="width:1px;background:rgba(255,255,255,0.15);"></div>
          <div>
            <div style="font-size:1.5rem;font-weight:800;color:#fff;font-family:Inter,sans-serif;"><span data-count="50" data-suffix="+">50+</span></div>
            <div style="font-size:0.78rem;color:rgba(255,255,255,0.6);font-weight:500;">Signature Dishes</div>
          </div>
          <div style="width:1px;background:rgba(255,255,255,0.15);"></div>
          <div>
            <div style="font-size:1.5rem;font-weight:800;color:#fff;font-family:Inter,sans-serif;"><span data-count="4.9" data-suffix="★">4.9★</span></div>
            <div style="font-size:0.78rem;color:rgba(255,255,255,0.6);font-weight:500;">Average Rating</div>
          </div>
        </div>
      </div>

      <div class="col-lg-6 d-none d-lg-block">
        <div class="hero-visual">
          <div class="hero-img-card">
            <img src="assets/img/dishes/starter-hero.jpg" alt="Paneer Tikka &amp; Kebabs">
          </div>
          <div class="hero-img-card">
            <img src="assets/img/dishes/biryani-hero.jpg" alt="Hyderabadi Dum Biryani">
          </div>
          <div class="hero-img-card">
            <img src="assets/img/dishes/dessert-hero.jpg" alt="Gulab Jamun &amp; Rasmalai">
          </div>
          <div class="hero-float f1"><i class="bi bi-geo-alt-fill"></i><div><b>Live Tracking</b><span>Kitchen → your venue</span></div></div>
          <div class="hero-float f2"><i class="bi bi-star-fill"></i><div><b>4.9 Rated</b><span>500+ happy events</span></div></div>
          <div class="hero-float f3"><i class="bi bi-people-fill"></i><div><b>Trained Crew</b><span>Chef, captain &amp; servers</span></div></div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ═══════════ TRUST STRIP ═══════════ -->
<?php $marq = [['bi-heart-fill','Weddings'],['bi-building','Corporate Events'],['bi-cup-hot-fill','Kitty Parties'],['bi-balloon-fill','Birthdays'],['bi-house-heart-fill','Housewarmings'],['bi-fire','Live Counters'],['bi-truck','Pin-to-Pin Delivery']]; ?>
<section class="sw-trust-strip" aria-label="Occasions we cater">
  <div class="container">
    <div class="sw-trust-list">
      <?php foreach ($marq as $m): ?><span class="sw-trust-item"><i class="bi <?= $m[0] ?>"></i><?= $m[1] ?></span><?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ═══════════ STATS STRIP ═══════════ -->
<section class="stats-strip">
  <div class="container">
    <div class="row text-center g-3">
      <div class="col-6 col-md-3"><div class="stat-item"><span class="num" data-count="500" data-suffix="+">500+</span><span class="lbl">Events Catered</span></div></div>
      <div class="col-6 col-md-3"><div class="stat-item"><span class="num" data-count="50" data-suffix="+">50+</span><span class="lbl">Menu Items</span></div></div>
      <div class="col-6 col-md-3"><div class="stat-item"><span class="num" data-count="9" data-suffix="+">9+</span><span class="lbl">Occasions Served</span></div></div>
      <div class="col-6 col-md-3"><div class="stat-item"><span class="num" data-count="4.9" data-suffix="★">4.9★</span><span class="lbl">Customer Rating</span></div></div>
    </div>
  </div>
</section>

<!-- ═══════════ 3 PACKAGES SHOWCASE ═══════════ -->
<?php if (!empty($estPkgs)): ?>
<section class="section-pad bg-soft" id="packages">
  <div class="container">
    <div class="section-header">
      <span class="section-label">Catering Packages</span>
      <h2 class="section-title">Choose Your Perfect Tier</h2>
      <p class="section-sub">Three curated catering packages crafted for intimate gatherings, grand weddings, and royal celebrations. Customise any package with extra dishes.</p>
    </div>

    <div class="row g-4 align-items-stretch">
      <?php foreach ($estPkgs as $idx => $pkg):
        $isFeatured = (stripos($pkg['badge'] ?? '', 'Best') !== false || $idx === 1);
        $feats = array_filter(array_map('trim', explode('|', $pkg['features'] ?? '')));
        $bookUrl = is_logged_in()
          ? 'booking.php?package_id=' . (int)$pkg['id']
          : 'login.php?next=' . urlencode('booking.php?package_id=' . (int)$pkg['id']);
      ?>
      <div class="col-lg-4">
        <div class="pkg-card <?= $isFeatured ? 'featured' : '' ?>">
          <?php if (!empty($pkg['badge'])): ?>
            <span class="pkg-badge"><i class="bi <?= $isFeatured ? 'bi-award-fill' : 'bi-stars' ?>"></i> <?= htmlspecialchars($pkg['badge']) ?></span>
          <?php endif; ?>
          <h3 class="pkg-name"><?= htmlspecialchars($pkg['name']) ?></h3>
          <p class="pkg-desc"><?= htmlspecialchars($pkg['description'] ?? '') ?></p>
          <div class="pkg-price">
            <span class="amt">₹<?= number_format($pkg['price_per_guest'], 0) ?></span>
            <span class="per">/ guest</span>
          </div>
          <ul class="pkg-feats">
            <?php foreach ($feats as $ft): ?>
              <li><i class="bi bi-check-circle-fill"></i><span><?= htmlspecialchars($ft) ?></span></li>
            <?php endforeach; ?>
          </ul>
          <a href="<?= $bookUrl ?>" class="<?= $isFeatured ? 'btn-cf-accent' : 'btn-cf-primary' ?> w-100" style="justify-content:center;">
            <i class="bi bi-calendar-check"></i> Choose <?= htmlspecialchars($pkg['name']) ?>
          </a>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ═══════════ OCCASIONS ═══════════ -->
<?php
$occasions = [
  ['icon'=>'bi-heart-fill',      'title'=>'Weddings & Receptions', 'type'=>'Wedding',          'guests'=>'100 – 1000 guests', 'desc'=>'Grand multi-cuisine spreads, live counters and elegant buffet or plated service for your big day.'],
  ['icon'=>'bi-building',        'title'=>'Offices & Corporate',   'type'=>'Office Lunch / Meeting','guests'=>'15 – 300 guests','desc'=>'Daily lunch boxes, board-meeting working lunches, team celebrations and annual-day dinners, on time, every time.'],
  ['icon'=>'bi-cup-hot-fill',    'title'=>'Kitty Parties',         'type'=>'Kitty Party',      'guests'=>'10 – 40 guests',    'desc'=>'Chaat counters, finger food, mocktails and light desserts, perfectly sized for small, cosy get-togethers.'],
  ['icon'=>'bi-balloon-fill',    'title'=>'Birthday Parties',      'type'=>'Birthday Party',   'guests'=>'20 – 200 guests',   'desc'=>'Kid-friendly menus, fun live stations and dessert tables that keep every age group happy.'],
  ['icon'=>'bi-gift-fill',       'title'=>'Baby Showers & Anniversaries','type'=>'Baby Shower','guests'=>'25 – 150 guests',   'desc'=>'Warm, thoughtfully plated menus for intimate family milestones and celebrations.'],
  ['icon'=>'bi-house-heart-fill','title'=>'Housewarming & Pooja',  'type'=>'Housewarming / Pooja','guests'=>'30 – 250 guests','desc'=>'Pure-veg satvik menus, traditional sweets and banana-leaf service for auspicious occasions.'],
  ['icon'=>'bi-mic-fill',        'title'=>'Conferences & Seminars','type'=>'Conference',       'guests'=>'50 – 500 guests',   'desc'=>'Tea and coffee breaks, working lunches and efficient service built around your schedule.'],
  ['icon'=>'bi-mortarboard-fill','title'=>'Graduation & Farewell', 'type'=>'Graduation Party', 'guests'=>'30 – 300 guests',   'desc'=>'Casual, crowd-pleasing menus for college, school and workplace send-offs.'],
  ['icon'=>'bi-stars',           'title'=>'Festival Gatherings',   'type'=>'Festival Gathering','guests'=>'30 – 500 guests',  'desc'=>'Diwali, Eid, Christmas, Pongal and more, with seasonal menus made for sharing.'],
];
?>
<section class="section-pad" id="occasions">
  <div class="container">
    <div class="section-header">
      <span class="section-label">Occasions We Cater</span>
      <h2 class="section-title">From Boardrooms to Banquet Halls</h2>
      <p class="section-sub">Whatever the gathering, small or grand, our chefs design a menu and service style that fits your guests, your venue and your budget.</p>
    </div>

    <div class="row g-4">
      <?php foreach ($occasions as $o):
        $href = is_logged_in()
          ? 'booking.php?event_type=' . urlencode($o['type'])
          : 'login.php?next=' . urlencode('booking.php?event_type=' . $o['type']); ?>
      <div class="col-sm-6 col-lg-4">
        <a href="<?= $href ?>" class="occasion-card">
          <div class="occasion-icon"><i class="bi <?= $o['icon'] ?>"></i></div>
          <h5><?= htmlspecialchars($o['title']) ?></h5>
          <p><?= htmlspecialchars($o['desc']) ?></p>
          <div class="occasion-foot">
            <span class="occasion-guests"><i class="bi bi-people"></i> <?= htmlspecialchars($o['guests']) ?></span>
            <span class="occasion-go">Plan it <i class="bi bi-arrow-right"></i></span>
          </div>
        </a>
      </div>
      <?php endforeach; ?>
    </div>

    <div class="service-styles">
      <div class="service-style"><i class="bi bi-collection"></i><div><strong>Buffet</strong><span>Self-serve spreads for large crowds</span></div></div>
      <div class="service-style"><i class="bi bi-person-raised-hand"></i><div><strong>Plated &amp; Served</strong><span>Table service for formal dinners</span></div></div>
      <div class="service-style"><i class="bi bi-fire"></i><div><strong>Live Counters</strong><span>Chefs cooking fresh in front of guests</span></div></div>
      <div class="service-style"><i class="bi bi-box-seam"></i><div><strong>Boxed Meals</strong><span>Neat, hygienic lunch boxes for offices</span></div></div>
    </div>
  </div>
</section>

<!-- ═══════════ MENU ═══════════ -->
<section class="section-pad bg-soft" id="menu">
  <div class="container">
    <div class="section-header">
      <span class="section-label">Our Menu</span>
      <h2 class="section-title">Explore Our Culinary Selection</h2>
      <p class="section-sub">Every dish is crafted fresh for your event. Browse by category and add your favourites during booking.</p>
    </div>

    <div class="d-flex flex-wrap justify-content-center align-items-center gap-2 mb-3">
      <div class="btn-group btn-group-sm" role="group" aria-label="Diet filter" id="dietFilter">
        <button type="button" class="btn btn-dark active" data-diet="all">All</button>
        <button type="button" class="btn btn-outline-success" data-diet="1"><span class="d-inline-block rounded-circle me-1" style="width:8px;height:8px;background:#16A34A;"></span>Pure Veg</button>
        <button type="button" class="btn btn-outline-danger" data-diet="0"><span class="d-inline-block rounded-circle me-1" style="width:8px;height:8px;background:#DC2626;"></span>Non-Veg</button>
      </div>
      <div class="position-relative" style="min-width:230px;max-width:280px;flex:1;">
        <i class="bi bi-search position-absolute top-50 translate-middle-y text-muted" style="left:12px;font-size:.85rem;"></i>
        <input type="search" id="menuSearch" class="form-control form-control-sm ps-4" placeholder="Search dishes (e.g. Biryani, Dosa)..." style="border-radius:30px;padding-left:34px!important;">
      </div>
    </div>

    <div class="cat-pills" id="catPills">
      <span class="cat-pill active" data-cat="all">All Dishes</span>
      <?php foreach ($categories as $cat): ?>
        <span class="cat-pill" data-cat="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></span>
      <?php endforeach; ?>
    </div>

    <div class="dish-grid" id="dishGrid">
      <?php foreach ($grouped as $cat => $items): foreach ($items as $item): ?>
        <div class="dish-card menu-dish" style="cursor:pointer;" data-id="<?= (int)$item['id'] ?>" data-cat="<?= htmlspecialchars($cat) ?>" data-veg="<?= $item['is_veg'] ? '1' : '0' ?>" data-price="<?= (float)$item['price'] ?>" data-title="<?= htmlspecialchars($item['name']) ?>" data-desc="<?= htmlspecialchars($item['description']) ?>" data-img="<?= htmlspecialchars($item['image_url'] ?: $catFallback) ?>" data-name="<?= htmlspecialchars(strtolower($item['name'] . ' ' . $item['description'])) ?>">
          <div class="dish-img-wrap">
            <?php
              $catFallback = match($cat) {
                'Starter'      => 'assets/img/dishes/starter.svg',
                'Main Course'  => 'assets/img/dishes/main.svg',
                'Dessert'      => 'assets/img/dishes/dessert.svg',
                'Beverage'     => 'assets/img/dishes/beverage.svg',
                'Live Counter' => 'assets/img/dishes/live.svg',
                default        => 'assets/img/dish-fallback.svg',
              };
            ?>
            <img
              src="<?= htmlspecialchars($item['image_url'] ?: $catFallback) ?>"
              alt="<?= htmlspecialchars($item['name']) ?>"
              loading="lazy"
              onerror="this.onerror=null;this.src='<?= $catFallback ?>';">
            <span class="diet-badge <?= $item['is_veg'] ? 'veg' : 'nonveg' ?>"></span>
            <span class="dish-price-tag">₹<?= number_format($item['price'], 0) ?>/guest</span>
          </div>
          <div class="dish-body">
            <div class="dish-name"><?= htmlspecialchars($item['name']) ?></div>
            <div class="dish-desc"><?= htmlspecialchars($item['description']) ?></div>
            <div class="mt-auto pt-2">
              <span style="font-size:0.75rem;background:rgba(24,24,27,0.07);color:var(--primary);padding:3px 10px;border-radius:20px;font-weight:600;"><?= htmlspecialchars($cat) ?></span>
            </div>
          </div>
        </div>
      <?php endforeach; endforeach; ?>
    </div>
    <div id="menuEmptyState" class="text-center py-4 text-muted small" style="display:none;">
      <i class="bi bi-search fs-4 d-block mb-1"></i>
      No dishes match your filter. Try switching category or clearing your search.
    </div>
  </div>
</section>

<!-- Dish Quick-View Modal -->
<div class="modal fade" id="dishModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg" style="border-radius:20px;overflow:hidden;">
      <div class="position-relative" style="height:220px;background:#18181B;">
        <img id="dmImg" src="" alt="" class="w-100 h-100" style="object-fit:cover;">
        <button type="button" class="btn-close btn-close-white position-absolute top-0 end-0 m-3" data-bs-dismiss="modal" aria-label="Close" style="background-color:rgba(24,24,27,0.75);padding:10px;border-radius:50%;opacity:1;"></button>
        <span id="dmPrice" class="position-absolute bottom-0 end-0 m-3 badge bg-dark text-warning px-3 py-2" style="font-size:.85rem;border-radius:20px;"></span>
      </div>
      <div class="modal-body p-4">
        <div class="d-flex align-items-center gap-2 mb-2">
          <span id="dmVeg" class="badge rounded-pill"></span>
          <span id="dmCat" class="badge text-bg-light border rounded-pill"></span>
        </div>
        <h4 id="dmTitle" class="mb-2" style="font-family:var(--font-display);"></h4>
        <p id="dmDesc" class="muted small mb-3"></p>
        <div class="p-3 rounded-3 bg-light border small mb-3">
          <div class="fw-bold mb-1" style="color:var(--primary);"><i class="bi bi-calculator me-1"></i>Estimated Add-On Cost</div>
          <div class="d-flex justify-content-between text-muted">
            <span>50 Guests: <strong class="text-dark" id="dmC50"></strong></span>
            <span>150 Guests: <strong class="text-dark" id="dmC150"></strong></span>
            <span>300 Guests: <strong class="text-dark" id="dmC300"></strong></span>
          </div>
        </div>
        <a href="booking.php" id="dmBookBtn" class="btn-cf-primary w-100" style="justify-content:center;">
          <i class="bi bi-plus-circle me-1"></i> Add This Dish to My Booking
        </a>
      </div>
    </div>
  </div>
</div>

<!-- ═══════════ WHY US ═══════════ -->
<section class="section-pad">
  <div class="container">
    <div class="section-header">
      <span class="section-label">Why Swadista</span>
      <h2 class="section-title">Everything You Need for a Perfect Event</h2>
    </div>
    <div class="row g-4">
      <div class="col-6 col-lg-3">
        <div class="why-card">
          <div class="why-icon"><i class="bi bi-calendar-check"></i></div>
          <h6>Easy Scheduling</h6>
          <p>Pick your date, occasion, and guest count in under 2 minutes.</p>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="why-card">
          <div class="why-icon"><i class="bi bi-receipt-cutoff"></i></div>
          <h6>Transparent Pricing</h6>
          <p>Live price calculator — no surprises, no hidden charges.</p>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="why-card">
          <div class="why-icon"><i class="bi bi-ui-checks-grid"></i></div>
          <h6>Custom Menus</h6>
          <p>Build a personalised menu from 50+ chef-crafted dishes.</p>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="why-card">
          <div class="why-icon"><i class="bi bi-shield-check"></i></div>
          <h6>Secure Advance Booking</h6>
          <p>Simple 30% advance payment locks your date and guarantees your slot.</p>
        </div>
      </div>
    </div>

    <!-- Swadista Kitchen & Hygiene Promise Strip -->
    <div class="mt-4 p-4 rounded-4 border d-flex flex-wrap justify-content-between align-items-center gap-3" style="background:linear-gradient(135deg,#FFFBEB 0%,#FFFFFF 100%);border-color:#FDE68A!important;">
      <div class="d-flex align-items-center gap-3">
        <div class="d-flex align-items-center justify-content-center rounded-circle flex-shrink-0" style="width:46px;height:46px;background:var(--primary);color:var(--accent-light);font-size:1.2rem;">
          <i class="bi bi-award-fill"></i>
        </div>
        <div>
          <div class="fw-bold" style="color:var(--primary);font-size:.98rem;">Swadista Kitchen &amp; Hygiene Guarantee</div>
          <div class="small muted mb-0">Every order is cooked fresh on event day in our Bantwal kitchen — never reheated, never outsourced.</div>
        </div>
      </div>
      <div class="d-flex flex-wrap gap-2 small fw-semibold">
        <span class="badge text-bg-light border px-3 py-2"><i class="bi bi-check-circle-fill text-success me-1"></i>100% Freshly Cooked</span>
        <span class="badge text-bg-light border px-3 py-2"><i class="bi bi-thermometer-sun text-warning me-1"></i>Hot Insulated Cambros</span>
        <span class="badge text-bg-light border px-3 py-2"><i class="bi bi-person-check-fill text-primary me-1"></i>Uniformed Crew</span>
      </div>
    </div>
  </div>
</section>

<!-- ═══════════ TRACKING FLOW ═══════════ -->
<section class="section-pad bg-soft" id="tracking">
  <div class="container">
    <div class="section-header">
      <span class="section-label">Live Order Tracking</span>
      <h2 class="section-title">Follow Your Food, Pin to Pin</h2>
      <p class="section-sub">From the moment you book to the last plate served, see every step live: payments, kitchen, delivery, our serving crew, and finally your review.</p>
    </div>
    <div class="flow-steps">
      <div class="flow-step"><div class="fi"><i class="bi bi-calendar-check"></i></div><h6>1. Book &amp; Pay</h6><p>Choose your occasion, lock your date with a small advance, and track every payment.</p></div>
      <div class="flow-step"><div class="fi"><i class="bi bi-fire"></i></div><h6>2. Kitchen Prep</h6><p>Our chefs cook your menu fresh. You see when preparation starts.</p></div>
      <div class="flow-step"><div class="fi"><i class="bi bi-truck"></i></div><h6>3. Dispatch</h6><p>Food leaves our kitchen for your venue pin, with vehicle and ETA shown.</p></div>
      <div class="flow-step"><div class="fi"><i class="bi bi-people-fill"></i></div><h6>4. Crew &amp; Serving</h6><p>Meet your chef, captain and serving staff, with their names and phone numbers.</p></div>
      <div class="flow-step"><div class="fi"><i class="bi bi-star-fill"></i></div><h6>5. Rate Your Event</h6><p>Review the food, service and punctuality once your event is complete.</p></div>
    </div>
    <div class="text-center mt-5">
      <a href="<?= is_logged_in() ? 'my_bookings.php' : 'track_order.php' ?>" class="btn-cf-primary"><i class="bi bi-geo"></i> <?= is_logged_in() ? 'Track My Orders' : 'Track an Order' ?></a>
    </div>
  </div>
</section>

<!-- ═══════════ INSTANT BUDGET & PORTION ESTIMATOR ═══════════ -->
<?php if (!empty($estPkgs)): ?>
<section class="section-pad" id="estimator">
  <div class="container">
    <div class="est-card">
      <div class="row align-items-center g-4">
        <div class="col-lg-7">
          <span class="badge bg-warning text-dark mb-2" style="font-weight:700;border-radius:20px;padding:6px 12px;"><i class="bi bi-calculator me-1"></i>Instant Catering Estimator</span>
          <h2 class="text-white mb-2" style="font-family:var(--font-display);">Plan Your Budget in 10 Seconds</h2>
          <p style="color:rgba(255,255,255,.75);font-size:.92rem;" class="mb-4">Slide your guest count and pick a package &amp; service style to get an instant estimate before booking.</p>

          <div class="mb-4">
            <div class="d-flex justify-content-between mb-1">
              <span class="small fw-semibold" style="color:rgba(255,255,255,.8);">Guest Count</span>
              <span class="fw-bold fs-5" style="color:var(--accent-light);" id="estGuestLbl">150 guests</span>
            </div>
            <input type="range" class="form-range" id="estGuests" min="50" max="1000" step="10" value="150">
            <div class="d-flex justify-content-between" style="font-size:.72rem;color:rgba(255,255,255,.55);"><span>50 (Min)</span><span>500</span><span>1,000 (Grand)</span></div>
          </div>

          <div class="mb-3">
            <div class="small fw-semibold mb-2" style="color:rgba(255,255,255,.8);">Package Tier</div>
            <div class="d-flex flex-wrap gap-2" id="estPkgPills">
              <?php foreach ($estPkgs as $idx => $ep): ?>
                <button type="button" class="est-pill <?= $idx === 0 ? 'active' : '' ?>" data-id="<?= (int)$ep['id'] ?>" data-price="<?= (float)$ep['price_per_guest'] ?>">
                  <?= htmlspecialchars($ep['name']) ?> (₹<?= number_format($ep['price_per_guest'], 0) ?>)
                </button>
              <?php endforeach; ?>
            </div>
          </div>

          <div>
            <div class="small fw-semibold mb-2" style="color:rgba(255,255,255,.8);">Service Style</div>
            <div class="d-flex flex-wrap gap-2" id="estStylePills">
              <?php foreach (['Buffet','Plated & Served','Live Counters','Boxed Meals'] as $si => $st): ?>
                <button type="button" class="est-pill <?= $si === 0 ? 'active' : '' ?>" data-style="<?= $st ?>"><?= $st ?></button>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <div class="col-lg-5">
          <div style="background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.16);border-radius:16px;padding:24px;">
            <div class="small text-uppercase" style="letter-spacing:1px;color:rgba(255,255,255,.6);">Estimated Total</div>
            <div class="fw-bold my-1" style="font-size:2.2rem;color:#fff;font-family:Inter,sans-serif;" id="estTotal">₹0</div>
            <div class="small mb-3" style="color:var(--accent-light);">30% Advance to Lock Date: <strong id="estAdvance">₹0</strong></div>
            <div class="d-flex justify-content-between py-2 border-top border-bottom" style="border-color:rgba(255,255,255,.12)!important;font-size:.82rem;">
              <span style="color:rgba(255,255,255,.7);">Recommended Crew</span>
              <strong id="estCrew">4–6 staff</strong>
            </div>
            <div class="mt-3 pt-2">
              <div class="small fw-semibold mb-1" style="color:rgba(255,255,255,.8);font-size:.78rem;"><i class="bi bi-calendar-event me-1"></i>Quick Check Date Availability</div>
              <div class="d-flex gap-2">
                <input type="date" id="estDate" class="form-control form-control-sm" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" style="background-color:rgba(255,255,255,.92);border:0;">
                <select id="estSlot" class="form-select form-select-sm" style="max-width:105px;background-color:rgba(255,255,255,.92);border:0;">
                  <option value="Day">Day</option>
                  <option value="Night">Night</option>
                </select>
              </div>
              <div id="estAvailMsg" class="small mt-2" style="min-height:18px;font-size:.78rem;color:rgba(255,255,255,.85);"></div>
            </div>
            <a href="booking.php" id="estBookBtn" class="btn-cf-accent w-100 mt-3" style="justify-content:center;">
              <i class="bi bi-calendar-check"></i> Book This Setup
            </a>
            <button type="button" id="estQuoteBtn" class="btn btn-sm btn-outline-light w-100 mt-2" style="border-radius:30px;opacity:.88;">
              <i class="bi bi-printer me-1"></i> Print / Save Quote PDF
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ═══════════ TESTIMONIALS ═══════════ -->
<section class="section-pad bg-soft">
  <div class="container">
    <div class="section-header">
      <span class="section-label">Reviews</span>
      <h2 class="section-title">What Our Clients Say</h2>
    </div>
    <div class="row g-4">
      <?php
        $liveRevs = [];
        $rvQ = $conn->query("SELECT f.rating, f.message, u.full_name, b.event_type, b.guest_count FROM feedback f JOIN users u ON f.user_id=u.id LEFT JOIN bookings b ON f.booking_id=b.id WHERE f.rating >= 4 ORDER BY f.created_at DESC LIMIT 3");
        if ($rvQ) while ($rr = $rvQ->fetch_assoc()) $liveRevs[] = $rr;
        if (empty($liveRevs)) {
          $liveRevs = [
            ['rating'=>5, 'message'=>'"Our wedding reception was handled beautifully, and the whole spread absolutely spectacular. Every guest was talking about the food. The live pasta counter was a huge hit!"', 'full_name'=>'Priya Suvarna', 'event_type'=>'Wedding', 'guest_count'=>350],
            ['rating'=>5, 'message'=>'"We booked Swadista for our annual corporate dinner. The booking process was so smooth, price calculator made budgeting easy, and the food quality was excellent."', 'full_name'=>'Rahul Kumar', 'event_type'=>'Corporate Event', 'guest_count'=>180],
            ['rating'=>4, 'message'=>'"Booked Swadista for my son\'s birthday. Very professional, the dessert table and chaat corner were loved by all the kids and adults alike!"', 'full_name'=>'Anjali Shetty', 'event_type'=>'Birthday Party', 'guest_count'=>80],
          ];
        }
        foreach ($liveRevs as $rv):
          $rStars = str_repeat('★', (int)$rv['rating']) . str_repeat('☆', 5 - (int)$rv['rating']);
          $rInit  = strtoupper(substr(trim($rv['full_name']), 0, 1) ?: 'S');
          $rRole  = ($rv['event_type'] ?: 'Verified Event') . ($rv['guest_count'] ? ' — ' . number_format((int)$rv['guest_count']) . ' Guests' : '');
      ?>
      <div class="col-md-4">
        <div class="testi-card">
          <div class="testi-stars"><?= $rStars ?></div>
          <p class="testi-text"><?= htmlspecialchars($rv['message']) ?></p>
          <div class="d-flex align-items-center gap-3">
            <div class="testi-avatar"><?= $rInit ?></div>
            <div><div class="testi-name"><?= htmlspecialchars($rv['full_name']) ?></div><div class="testi-role"><?= htmlspecialchars($rRole) ?></div></div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ═══════════ CTA BANNER ═══════════ -->
<section class="section-pad">
  <div class="container">
    <div class="cta-banner">
      <div class="row align-items-center gy-4" style="position:relative;z-index:1;">
        <div class="col-lg-7">
          <h2 style="font-size:2rem;">Ready to plan your next event?</h2>
          <p class="mt-2">Book your catering today and let our team take care of every delicious detail.</p>
        </div>
        <div class="col-lg-5 d-flex gap-3 justify-content-lg-end flex-wrap">
          <a href="<?= is_logged_in() ? 'booking.php' : 'register.php' ?>" class="btn-cf-accent">
            <i class="bi bi-calendar-plus"></i> Book Now
          </a>
          <a href="contact.php" class="btn-hero-outline" style="border-color:rgba(255,255,255,0.4);">
            <i class="bi bi-chat-dots"></i> Talk to Us
          </a>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<script src="assets/js/script.js"></script>
<script>
(function(){
  var g = document.getElementById('estGuests');
  if (!g) return;
  var gLbl = document.getElementById('estGuestLbl');
  var totEl = document.getElementById('estTotal');
  var advEl = document.getElementById('estAdvance');
  var crewEl = document.getElementById('estCrew');
  var btn = document.getElementById('estBookBtn');
  var pkgPills = document.querySelectorAll('#estPkgPills .est-pill');
  var styPills = document.querySelectorAll('#estStylePills .est-pill');
  var curPkg = pkgPills[0] ? { id: pkgPills[0].dataset.id, name: pkgPills[0].textContent.trim(), price: parseFloat(pkgPills[0].dataset.price) } : { id: 1, name: 'Classic Service', price: 499 };
  var curStyle = 'Buffet';
  var dateEl = document.getElementById('estDate');
  var slotEl = document.getElementById('estSlot');
  var availEl = document.getElementById('estAvailMsg');
  var quoteBtn = document.getElementById('estQuoteBtn');

  function updateEst() {
    var guests = parseInt(g.value, 10) || 150;
    var total = guests * curPkg.price;
    var adv = Math.round(total * 0.30);
    var crew = Math.max(2, Math.ceil(guests / 25));
    gLbl.textContent = guests.toLocaleString('en-IN') + ' guests';
    totEl.textContent = '₹' + total.toLocaleString('en-IN');
    advEl.textContent = '₹' + adv.toLocaleString('en-IN');
    crewEl.textContent = crew + '–' + (crew + 2) + ' staff (Chef + Servers)';
    var dtParam = (dateEl && dateEl.value) ? '&event_date=' + encodeURIComponent(dateEl.value) : '';
    var slParam = (slotEl && slotEl.value) ? '&slot=' + encodeURIComponent(slotEl.value) : '';
    btn.href = 'booking.php?package_id=' + encodeURIComponent(curPkg.id) + '&guests=' + guests + '&style=' + encodeURIComponent(curStyle) + dtParam + slParam;
  }
  function checkEstDate() {
    if (!dateEl || !dateEl.value || !availEl) return;
    availEl.textContent = 'Checking kitchen & crew availability...';
    availEl.style.color = 'rgba(255,255,255,.75)';
    fetch('check_availability.php?date=' + encodeURIComponent(dateEl.value) + '&slot=' + encodeURIComponent(slotEl ? slotEl.value : 'Day'))
      .then(function(r){ return r.json(); })
      .then(function(d){
        availEl.textContent = d.msg || '';
        availEl.style.color = d.ok ? (d.status === 'limited' ? '#FDE68A' : '#86EFAC') : '#FCA5A5';
      }).catch(function(){ availEl.textContent = ''; });
    updateEst();
  }
  if (dateEl) dateEl.addEventListener('change', checkEstDate);
  if (slotEl) slotEl.addEventListener('change', checkEstDate);
  g.addEventListener('input', updateEst);
  pkgPills.forEach(function(p){ p.addEventListener('click', function(){ pkgPills.forEach(x=>x.classList.remove('active')); this.classList.add('active'); curPkg = { id: this.dataset.id, name: this.textContent.trim(), price: parseFloat(this.dataset.price) }; updateEst(); }); });
  styPills.forEach(function(p){ p.addEventListener('click', function(){ styPills.forEach(x=>x.classList.remove('active')); this.classList.add('active'); curStyle = this.dataset.style; updateEst(); }); });
  if (quoteBtn) {
    quoteBtn.addEventListener('click', function(){
      var guests = parseInt(g.value, 10) || 150;
      var total  = guests * curPkg.price;
      var adv    = Math.round(total * 0.30);
      var bal    = total - adv;
      var crew   = Math.max(2, Math.ceil(guests / 25));
      var evDt   = (dateEl && dateEl.value) ? dateEl.value + ' (' + (slotEl ? slotEl.value : 'Day') + ')' : 'To be selected';
      var w = window.open('', '_blank', 'width=720,height=680');
      if (!w) return;
      w.document.write('<!DOCTYPE html><html><head><title>Swadista Catering Quote</title><style>body{font-family:Segoe UI,Arial,sans-serif;padding:36px;color:#18181B;max-width:640px;margin:auto}h1{margin:0 0 4px;font-size:24px}p.sub{color:#6B7280;margin:0 0 24px;font-size:13px}table{width:100%;border-collapse:collapse;margin-bottom:20px}td{padding:10px 8px;border-bottom:1px solid #E4E4E7;font-size:14px}td:last-child{text-align:right;font-weight:600}.tot{font-size:18px;font-weight:800;background:#FAFAFA}.note{font-size:12px;color:#6B7280;margin-top:16px}</style></head><body>' +
        '<h1>Swadista Caterers — Estimate Quote</h1><p class="sub">Main Road, Bantwal - 574211 · +91 98765 43210 · swadistcaterers@gmail.com</p>' +
        '<table><tr><td>Package Tier</td><td>' + curPkg.name.replace(/</g,'&lt;') + '</td></tr>' +
        '<tr><td>Service Style</td><td>' + curStyle + '</td></tr>' +
        '<tr><td>Guest Count</td><td>' + guests.toLocaleString('en-IN') + ' guests</td></tr>' +
        '<tr><td>Preferred Event Date</td><td>' + evDt + '</td></tr>' +
        '<tr><td>Recommended Service Crew</td><td>' + crew + '–' + (crew + 2) + ' staff</td></tr>' +
        '<tr class="tot"><td>Estimated Total</td><td>₹' + total.toLocaleString('en-IN') + '</td></tr>' +
        '<tr><td>30% Advance to Lock Date</td><td>₹' + adv.toLocaleString('en-IN') + '</td></tr>' +
        '<tr><td>Remaining Balance (Event Day)</td><td>₹' + bal.toLocaleString('en-IN') + '</td></tr></table>' +
        '<p class="note">Note: Extra dishes or live counters added during booking will be itemized separately. Valid for 7 days from ' + new Date().toLocaleDateString('en-IN') + '.</p>' +
        '<script>window.print();<\/script></body></html>');
      w.document.close();
    });
  }
  updateEst();
})();

(function(){
  var isLogged = <?= is_logged_in() ? 'true' : 'false' ?>;
  var modalEl = document.getElementById('dishModal');
  if (!modalEl || !window.bootstrap) return;
  var modal = new bootstrap.Modal(modalEl);
  document.querySelectorAll('.menu-dish').forEach(function(card){
    card.addEventListener('click', function(){
      var id = card.dataset.id, p = parseFloat(card.dataset.price || 0);
      document.getElementById('dmImg').src = card.dataset.img || '';
      document.getElementById('dmTitle').textContent = card.dataset.title || '';
      document.getElementById('dmDesc').textContent = card.dataset.desc || '';
      document.getElementById('dmCat').textContent = card.dataset.cat || '';
      document.getElementById('dmPrice').textContent = '₹' + p.toLocaleString('en-IN') + ' / guest';
      var vegEl = document.getElementById('dmVeg');
      var isVeg = card.dataset.veg === '1';
      vegEl.textContent = isVeg ? '🟢 Pure Veg' : '🔴 Non-Veg';
      vegEl.className = 'badge rounded-pill ' + (isVeg ? 'text-bg-success' : 'text-bg-danger');
      document.getElementById('dmC50').textContent = '₹' + (p * 50).toLocaleString('en-IN');
      document.getElementById('dmC150').textContent = '₹' + (p * 150).toLocaleString('en-IN');
      document.getElementById('dmC300').textContent = '₹' + (p * 300).toLocaleString('en-IN');
      var nextUrl = 'booking.php?add_dish=' + encodeURIComponent(id);
      document.getElementById('dmBookBtn').href = isLogged ? nextUrl : ('login.php?next=' + encodeURIComponent(nextUrl));
      modal.show();
    });
  });
})();
</script>
</body></html>
