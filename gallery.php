<?php
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/functions.php';
$baseUrl=''; $pageTitle='Gallery';
require_once __DIR__.'/includes/header.php';
?>
<link href="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css" rel="stylesheet">
<div style="padding-top:80px;"></div>

<section style="background:var(--dark);padding:70px 0 50px;text-align:center;" data-aos="fade-up">
  <div class="container">
    <div class="section-label" style="justify-content:center;">Our Gallery</div>
    <h1 class="section-title" style="color:#fff;font-size:clamp(2rem,4vw,3rem);">A Visual Feast</h1>
    <p style="color:rgba(255,255,255,0.6);max-width:500px;margin:0 auto;">Every photo tells the story of an unforgettable event. Browse our collection of weddings, corporate events, and outdoor celebrations.</p>
  </div>
</section>

<section class="section-pad section-dark2">
  <div class="container">
    <!-- Filter Pills -->
    <div class="d-flex flex-wrap gap-2 justify-content-center mb-5" id="galleryPills" data-aos="fade-up">
      <span class="cat-pill-dark active" data-filter="all">All Events</span>
      <span class="cat-pill-dark" data-filter="wedding">💍 Weddings</span>
      <span class="cat-pill-dark" data-filter="corporate">🏢 Corporate</span>
      <span class="cat-pill-dark" data-filter="outdoor">🌿 Outdoor</span>
      <span class="cat-pill-dark" data-filter="food">🍽️ Food</span>
    </div>

    <?php
    $images=[
      ['https://images.unsplash.com/photo-1555244162-803834f70033?w=800&h=600&fit=crop','Wedding Banquet Hall','wedding','tall'],
      ['https://images.unsplash.com/photo-1567188040759-fb8a883dc6d8?w=600&h=400&fit=crop','Paneer Tikka Platter','food',''],
      ['https://images.unsplash.com/photo-1414235077428-338989a2e8c0?w=600&h=400&fit=crop','Corporate Gala Dinner','corporate',''],
      ['https://images.unsplash.com/photo-1544025162-d76694265947?w=800&h=500&fit=crop','Outdoor BBQ Setup','outdoor','wide'],
      ['https://images.unsplash.com/photo-1603894584373-5ac82b2ae398?w=600&h=400&fit=crop','Butter Chicken Special','food',''],
      ['https://images.unsplash.com/photo-1563379091339-03b21ab4a4f8?w=600&h=400&fit=crop','Biryani Live Counter','food','tall'],
      ['https://images.unsplash.com/photo-1601303516606-6e39d3f5e98e?w=600&h=400&fit=crop','Dessert Station','food',''],
      ['https://images.unsplash.com/photo-1546833999-b9f581a1996d?w=600&h=400&fit=crop','Dal Makhani Signature','food',''],
      ['https://images.unsplash.com/photo-1585937421612-70a008356fbe?w=800&h=500&fit=crop','Wedding Reception Spread','wedding','wide'],
      ['https://images.unsplash.com/photo-1513558161293-cdaf765ed2fd?w=600&h=400&fit=crop','Welcome Drink Counter','corporate',''],
      ['https://images.unsplash.com/photo-1544943910-4c1dc44aab44?w=600&h=400&fit=crop','Starter Platter','food',''],
      ['https://images.unsplash.com/photo-1574484284002-952d92456975?w=600&h=400&fit=crop','Main Course Spread','outdoor',''],
    ];
    ?>
    <div class="gallery-grid" id="galleryGrid" data-aos="fade-up" data-aos-delay="100">
      <?php foreach($images as $i=>$img): ?>
      <div class="gallery-item <?= $img[3] ?>" data-category="<?= $img[2] ?>"
        onclick="openLightbox('<?= $img[0] ?>','<?= htmlspecialchars($img[1]) ?>')">
        <img src="<?= $img[0] ?>" alt="<?= htmlspecialchars($img[1]) ?>" loading="lazy"
          onerror="this.parentElement.style.background='#1a3a20';this.remove()">
        <div class="gallery-overlay">
          <span><i class="bi bi-zoom-in me-1"></i><?= htmlspecialchars($img[1]) ?></span>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- Lightbox -->
<div class="lightbox" id="lightbox" onclick="closeLightbox()">
  <button class="lightbox-close" onclick="closeLightbox()"><i class="bi bi-x-lg"></i></button>
  <img id="lightboxImg" src="" alt="">
</div>

<?php require_once __DIR__.'/includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js"></script>
<style>
.cat-pill-dark{padding:9px 20px;border-radius:30px;border:1.5px solid rgba(255,255,255,0.15);background:rgba(255,255,255,0.05);color:rgba(255,255,255,0.7);font-size:0.86rem;font-weight:600;cursor:pointer;transition:all .2s;white-space:nowrap;}
.cat-pill-dark:hover{border-color:var(--gold);color:var(--gold-light);}
.cat-pill-dark.active{background:linear-gradient(135deg,var(--primary),var(--primary-mid));border-color:transparent;color:#fff;}
</style>
<script>
function openLightbox(src,alt){
  document.getElementById('lightboxImg').src=src;
  document.getElementById('lightboxImg').alt=alt;
  document.getElementById('lightbox').classList.add('open');
  document.body.style.overflow='hidden';
}
function closeLightbox(){
  document.getElementById('lightbox').classList.remove('open');
  document.body.style.overflow='';
}
document.addEventListener('keydown',e=>{ if(e.key==='Escape') closeLightbox(); });

/* Gallery filter */
document.querySelectorAll('.cat-pill-dark').forEach(p=>{
  p.addEventListener('click',function(){
    document.querySelectorAll('.cat-pill-dark').forEach(x=>x.classList.remove('active'));
    this.classList.add('active');
    const f=this.dataset.filter;
    document.querySelectorAll('.gallery-item').forEach(item=>{
      const show=f==='all'||item.dataset.category===f;
      item.style.display=show?'':'none';
      if(show) gsap.from(item,{scale:0.9,opacity:0,duration:0.4,ease:'power2.out'});
    });
  });
});
</script>
</body></html>
