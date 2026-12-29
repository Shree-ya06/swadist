<?php
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/functions.php';
$baseUrl=''; $pageTitle='About Us';
require_once __DIR__.'/includes/header.php';
?>
<div style="padding-top:80px;"></div>
<section class="section-pad" style="background:var(--dark);color:#fff;min-height:60vh;display:flex;align-items:center;">
  <div class="container">
    <div class="row align-items-center g-5">
      <div class="col-lg-6" data-aos="fade-right">
        <div class="about-image-stack">
          <img class="about-img-main" src="https://images.unsplash.com/photo-1414235077428-338989a2e8c0?w=700&h=500&fit=crop" alt="Our Team" onerror="this.style.background='#1a3a20'">
          <img class="about-img-accent" src="https://images.unsplash.com/photo-1555244162-803834f70033?w=500&h=350&fit=crop" alt="Event" onerror="this.style.background='#0d3320'">
          <div class="about-exp-badge"><span class="num">5+</span><span class="lbl">Years of<br>Excellence</span></div>
        </div>
      </div>
      <div class="col-lg-6" data-aos="fade-left">
        <div class="section-label">Our Story</div>
        <h2 class="section-title" style="color:#fff;">Born from a Passion for Food & People</h2>
        <p style="color:rgba(255,255,255,0.7);line-height:1.8;margin-bottom:20px;">CaterFlow was founded in 2019 with one simple belief — every event deserves extraordinary food. What started as a small team of five passionate chefs has grown into a full-scale catering powerhouse serving 500+ events across India.</p>
        <p style="color:rgba(255,255,255,0.7);line-height:1.8;margin-bottom:28px;">We combine traditional Indian culinary wisdom with modern presentation techniques to deliver experiences that guests remember long after the event ends.</p>
        <div class="row g-3 mb-4">
          <?php $vals=[['🍽️','50+ Dishes','Crafted with fresh ingredients'],['👨‍🍳','25+ Chefs','Experienced culinary team'],['📍','12 Cities','Pan-India operations'],['⭐','4.9 Rating','Consistently excellent']];
          foreach($vals as $v): ?>
          <div class="col-6">
            <div style="background:rgba(255,255,255,0.05);border:1px solid rgba(255,255,255,0.1);border-radius:12px;padding:16px;" data-aos="zoom-in">
              <div style="font-size:1.5rem;margin-bottom:6px;"><?= $v[0] ?></div>
              <div style="font-weight:700;color:#fff;font-size:0.9rem;"><?= $v[1] ?></div>
              <div style="font-size:0.76rem;color:rgba(255,255,255,0.5);margin-top:2px;"><?= $v[2] ?></div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <a href="booking.php" class="btn-gold"><i class="bi bi-calendar-plus"></i> Book With Us</a>
      </div>
    </div>
  </div>
</section>

<section class="section-pad">
  <div class="container">
    <div class="section-header centered" data-aos="fade-up">
      <div class="section-label">Our Values</div>
      <h2 class="section-title">What Drives Us Every Day</h2>
    </div>
    <div class="row g-4">
      <?php $vals=[['bi-heart','Passion','Every dish we prepare carries the love and dedication of our culinary team.'],['bi-shield-check','Quality','We never compromise on ingredient freshness or food safety standards.'],['bi-people','People First','Our clients\' vision always comes first — we execute it flawlessly.'],['bi-lightbulb','Innovation','We blend traditional recipes with modern techniques and presentation.']];
      foreach($vals as $i=>$v): ?>
      <div class="col-md-6 col-lg-3" data-aos="fade-up" data-aos-delay="<?= $i*80 ?>">
        <div class="service-card p-4 text-center h-100" style="border-top:3px solid var(--gold);">
          <div style="width:56px;height:56px;background:linear-gradient(135deg,var(--primary),var(--primary-mid));border-radius:16px;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;box-shadow:0 4px 14px rgba(26,92,58,0.3);"><i class="bi <?= $v[0] ?>" style="font-size:1.3rem;color:#fff;"></i></div>
          <h6 style="font-weight:700;margin-bottom:8px;"><?= $v[1] ?></h6>
          <p style="font-size:0.84rem;color:var(--text-muted);margin:0;"><?= $v[2] ?></p>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php require_once __DIR__.'/includes/footer.php'; ?>
</body></html>
