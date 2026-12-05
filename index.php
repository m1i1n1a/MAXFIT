<?php
/* Storefront. Pixels come from the admin panel settings. */
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/schema.php';
require __DIR__ . '/app/orders.php';
require __DIR__ . '/app/pixels.php';
header('Content-Type: text/html; charset=utf-8');

/* Shipping + price are baked into the HTML so the order form renders instantly
   and still works on slow/flaky mobile networks even if /api/config.php fails. */
$store_cfg = ['price' => 1450, 'max_qty' => 10, 'orders_open' => true, 'closed_message' => '',
              'whatsapp' => '', 'has_coupons' => false, 'governorates' => [], 'form_token' => ''];
try {
    $store_cfg['price'] = (int)setting('price', 1450);
    $store_cfg['max_qty'] = max(1, (int)setting('max_qty', 10));
    $store_cfg['orders_open'] = setting('orders_open', '1') === '1';
    $store_cfg['closed_message'] = (string)setting('closed_message', '');
    $store_cfg['whatsapp'] = preg_replace('/\D/', '', (string)setting('store_whatsapp', ''));
    $store_cfg['form_token'] = form_token();
    $store_cfg['governorates'] = array_map(function ($g) {
        return ['id' => (int)$g['id'], 'name' => $g['name'], 'ship' => (int)$g['ship'], 'note' => $g['note'], 'areas' => []];
    }, shipping_table(true));
    $store_cfg['has_coupons'] = (bool)q("SELECT 1 FROM coupons WHERE active = 1 AND (expires_at IS NULL OR expires_at > ?) LIMIT 1", [now()])->fetchColumn();
} catch (Throwable $t) {
    // Never let a database hiccup blank the storefront; the form falls back to /api/config.php.
    error_log('[store] boot: ' . $t->getMessage());
    $store_cfg['form_token'] = '';
}
$displayPrice = (int)$store_cfg['price'];
?><!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title>MaxFit — جهازين في جهاز واحد | تمارين منزلية احترافية</title>
<meta name="description" content="MaxFit جهاز مقاومة محمول بقطعتين يعمل كجهازين في جهاز واحد: تمارين البطن والصدر والجري، وتمارين السحب والعضلات العلوية. اطلب الآن بـ <?= $displayPrice ?> جنيه.">
<meta name="theme-color" content="#080B14">
<meta property="og:title" content="MaxFit — جهازين في جهاز واحد">
<meta property="og:description" content="جيم كامل في حجم صغير. مقاومة متدرجة بدون أوزان.">
<meta property="og:image" content="assets/img/logo.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@300;400;500;700;800;900&display=swap" rel="stylesheet">
<?php
$_v = fn($f) => (string)@filemtime(__DIR__ . '/' . $f);
?><link rel="stylesheet" href="assets/style.css?v=<?= $_v('assets/style.css') ?>">
<link rel="icon" type="image/png" href="assets/img/logo.png">
<link rel="apple-touch-icon" href="assets/img/logo.png">
<?= pixels_head_html() ?>
</head>
<body>

<div class="bg-glow" aria-hidden="true"></div>

<header class="site-header">
  <a class="logo" href="#/">
    <span class="logo-mark" aria-hidden="true"><img src="assets/img/logo.png" alt=""></span>
    <span class="logo-text">MAX<em>FIT</em></span>
  </a>
  <nav class="site-nav" id="siteNav">
    <a href="#/" data-nav="home">الرئيسية</a>
    <a href="#/exercises" data-nav="exercises">دليل التمارين</a>
    <a href="#/order" data-nav="order">اطلب الآن</a>
    <a href="#/track" data-nav="track">تتبع طلبك</a>
  </nav>
  <a class="btn btn-sm btn-primary header-cta" href="#/order">اطلب الآن</a>
  <button class="nav-toggle" id="navToggle" aria-label="القائمة">☰</button>
</header>

<main id="app">

  <!-- ============ HOME ============ -->
  <section class="view" id="view-home">

    <div class="hero">
      <div class="hero-copy">
        <span class="pill"><span class="dot"></span>قطعتان · جهازان · تدريب واحد</span>
        <h1>جهازين في <span class="grad">جهاز واحد</span></h1>
        <p class="lead">
          MaxFit جهاز مقاومة محمول بيتكوّن من قطعتين: <strong>قطعة بمقابض</strong> في الطرفين،
          و<strong>قطعة بحزام</strong>. استخدمهما معاً وهتحصل على جيم كامل في حجم صغير —
          صدر، ظهر، بطن، أرجل، أكتاف، وجري في مكانك.
        </p>
        <div class="price-row">
          <div class="price"><span class="amount"><?= $displayPrice ?></span><span class="cur">جنيه</span></div>
          <div class="price-note">للجهاز الواحد · قطعتان (مقابض + حزام) · دليل التمارين كامل على الموقع</div>
        </div>
        <div class="hero-actions">
          <a class="btn btn-primary btn-lg" href="#/order">اطلب الآن</a>
          <a class="btn btn-ghost btn-lg" href="#/exercises">شاهد التمارين</a>
        </div>
        <ul class="hero-facts">
          <li>✔ مقاومة تتزايد مع المسافة — لا أوزان ولا أرقام كيلو</li>
          <li>✔ مستويات صعوبة متعددة تناسب المبتدئ والمحترف</li>
          <li>✔ توصيل لحد باب البيت في أسرع وقت</li>
        </ul>
      </div>
      <div class="hero-media">
        <div class="hero-logo">
          <img src="assets/img/logo.png" alt="لوجو MaxFit" loading="eager">
        </div>
        <div class="float-card fc-1"><b>64</b><span>تمرين بالصور</span></div>
        <div class="float-card fc-2"><b>8</b><span>أقسام عضلية</span></div>
      </div>
    </div>

    <section class="strip">
      <div class="strip-item"><b>64</b><span>تمرين مصوّر بالشرح</span></div>
      <div class="strip-item"><b>2</b><span>قطعة = جهازين</span></div>
      <div class="strip-item"><b>&lt;1 كجم</b><span>وزن الجهاز</span></div>
      <div class="strip-item"><b>48 ساعة</b><span>أسرع توصيل</span></div>
    </section>

    <section class="section">
      <div class="section-head">
        <h2>ليه MaxFit مختلف؟</h2>
        <p>تصميم بيتحرّك مع جسمك، مش جهاز بيتحرّك انت حواليه.</p>
      </div>
      <div class="grid grid-3">
        <article class="card feature">
          <div class="ico">🧲</div>
          <h3>مقاومة ذكية متغيرة</h3>
          <p>كل ما تبعد عن نقطة التثبيت، المقاومة تزيد. تحكم كامل في الشدة من غير ما تشيل أوزان أو تغير أحبال.</p>
        </article>
        <article class="card feature">
          <div class="ico">🧩</div>
          <h3>قطعتان — وظيفتان</h3>
          <p>قطعة الحزام للبطن والصدر والجري في المكان، وقطعة المقابض للسحب والظهر والبايسبس والأكتاف.</p>
        </article>
        <article class="card feature">
          <div class="ico">🧳</div>
          <h3>خفيف وبيتنقل معاك</h3>
          <p>جهاز صغير وخفيف، تمرّن في البيت أو الشغل أو السفر — من غير أعذار.</p>
        </article>
        <article class="card feature">
          <div class="ico">🎯</div>
          <h3>مناسب لكل المستويات</h3>
          <p>من المبتدئ للمحترف: تمارين بدرجات صعوبة متدرجة في الدليل، وتتحكم في الشدة بنفسك.</p>
        </article>
        <article class="card feature">
          <div class="ico">📘</div>
          <h3>دليل تمارين كامل على الموقع</h3>
          <p>مكتبة تمارين كاملة مصنّفة بالعضلة ومستوى الصعوبة، مع صور توضيحية لكل حركة — مفتوحة دايماً من أي موبايل.</p>
        </article>
        <article class="card feature">
          <div class="ico">💳</div>
          <h3>الدفع عند الاستلام</h3>
          <p>تستلم الجهاز وتتأكد منه الأول، وبعدين تدفع. مفيش دفع مقدم ولا مخاطرة.</p>
        </article>
      </div>
    </section>

    <section class="section section-alt">
      <div class="section-head">
        <h2>إزاي بيشتغل؟</h2>
        <p>ثلاث خطوات وتبدأ تمرّن.</p>
      </div>
      <ol class="steps">
        <li><span class="step-n">01</span><h3>ثبّت القطعة</h3><p>اربط الجهاز في مكان ثابت زي الباب أو عمود.</p></li>
        <li><span class="step-n">02</span><h3>اسحب وابعد</h3><p>كل ما تبعد جسمك عن نقطة التثبيت، المقاومة تزيد تدريجياً.</p></li>
        <li><span class="step-n">03</span><h3>غيّر التمرين</h3><p>بدّل بين الحزام والمقابض لتغطية كل عضلات الجسم في نفس الجلسة.</p></li>
      </ol>
    </section>

    <section class="section">
      <div class="section-head">
        <h2>إيه اللي بتستلمه بالظبط</h2>
        <p>جهازك بيتكوّن من قطعتين، ودليل التمارين الكامل على الموقع.</p>
      </div>
      <div class="grid grid-3">
        <article class="card box-item">
          <span class="box-n">01</span>
          <h3>قطعة المقابض</h3>
          <p>أحبال مقاومة بمقابض في الطرفين — للسحب والظهر والبايسبس والأكتاف والصدر.</p>
        </article>
        <article class="card box-item">
          <span class="box-n">02</span>
          <h3>قطعة الحزام</h3>
          <p>أحبال مقاومة بحزام — للبطن والضغط والجري في المكان والسكوات وغيرها كتير.</p>
        </article>
        <article class="card box-item box-note">
          <span class="box-n">03</span>
          <h3>دليل التمارين — على الموقع</h3>
          <p>مكتبة تمارين كاملة بالصور، مفتوحة دايماً من أي موبايل.</p>
        </article>
      </div>
      <div class="specs">
        <div class="spec"><span>الدفع</span><b>عند الاستلام</b></div>
        <div class="spec"><span>المقاومة</span><b>متغيرة حسب المسافة</b></div>
        <div class="spec"><span>عدد القطع</span><b>قطعتان</b></div>
        <div class="spec"><span>الدليل</span><b>أونلاين على الموقع</b></div>
      </div>
    </section>

    <section class="section">
      <div class="section-head">
        <h2>نظرة سريعة على التمارين</h2>
        <p>عينة من دليل التمارين — افتح الدليل الكامل للتصنيفات والمستويات.</p>
      </div>
      <div class="grid grid-4" id="homeExercises"></div>
      <div class="center"><a class="btn btn-primary" href="#/exercises">افتح دليل التمارين الشامل</a></div>
    </section>

    <section class="section testimonials">
      <div class="section-head"><h2>آراء المشترين</h2></div>
      <div class="grid grid-3">
        <blockquote class="card quote"><p>«بقالي ٣ أسابيع شغال عليه، والفرق في بطني باين جداً. وأحلى حاجة إني باخده معايا وأنا مسافر.»</p><cite>— أحمد م. · القاهرة</cite></blockquote>
        <blockquote class="card quote"><p>«كنت فاكراه حبل مقاومة عادي، بس بجد القطعتين فرقوا معايا جامد. والجري في المكان ده بيهدّ الحيل 😅»</p><cite>— سارة ع. · الإسكندرية</cite></blockquote>
        <blockquote class="card quote"><p>«وصلني في يومين ودفعت لما استلمت. الجهاز خفيف أوي وعملي على الآخر.»</p><cite>— محمود ر. · المنصورة</cite></blockquote>
      </div>
    </section>

    <section class="section">
      <div class="section-head">
        <h2>أسئلة شائعة</h2>
        <p>كل اللي محتاج تعرفه قبل الطلب.</p>
      </div>
      <div class="faq">
        <details class="faq-item" open>
          <summary>الجهاز بيتكوّن من إيه؟</summary>
          <p>من قطعتين: قطعة أحبال مقاومة بمقابض في الطرفين، وقطعة أحبال مقاومة بحزام. كل قطعة بتشتغل لوحدها، والاتنين مع بعض بيغطّوا الجسم كله.</p>
        </details>
        <details class="faq-item">
          <summary>فين دليل التمارين؟</summary>
          <p>الدليل كامل على الموقع في صفحة «دليل التمارين»، مصنّف بالعضلة ومستوى الصعوبة، وبصور توضيحية لكل حركة. بيتم تحديثه وإضافة تمارين جديدة باستمرار.</p>
        </details>
        <details class="faq-item">
          <summary>إزاي أزوّد المقاومة؟</summary>
          <p>مش محتاج تغيّر أحبال ولا أوزان: كل ما تبعد جسمك عن نقطة التثبيت، المقاومة تزيد تدريجياً. تحكّم كامل في الشدة من وضع جسمك.</p>
        </details>
        <details class="faq-item">
          <summary>الدفع والتوصيل؟</summary>
          <p>الدفع عند الاستلام، وتقدر تعاين الجهاز قبل ما تدفع. بنوصّل لكل محافظات مصر لحد باب البيت: القاهرة والجيزة 60 ج.م، الإسكندرية 75 ج.م، الدلتا ومدن القناة 85 ج.م، الصعيد من 95 لـ 105 ج.م، والبحر الأحمر والوادي الجديد 145 ج.م، وسيناء 190 ج.م. سعر الشحن بالظبط بيظهرلك في صفحة الطلب أول ما تختار محافظتك.</p>
        </details>
        <details class="faq-item">
          <summary>إزاي أتابع طلبي؟</summary>
          <p>بعد ما تطلب هيظهرلك رقم الطلب. ادخل على صفحة «تتبع طلبك» واكتب رقم الطلب ورقم موبايلك، وهتشوف الطلب وصل لفين.</p>
        </details>
      </div>
    </section>

    <section class="section cta-band">
      <h2>ابدأ من النهاردة</h2>
      <p><?= $displayPrice ?> جنيه · قطعتان · دفع عند الاستلام</p>
      <a class="btn btn-primary btn-lg" href="#/order">اطلب الآن</a>
    </section>
  </section>

  <!-- ============ EXERCISES ============ -->
  <section class="view" id="view-exercises" hidden>
    <div class="page-head ex-hero">
      <span class="pill"><span class="dot"></span>64 تمريناً بالصور والشرح الكامل</span>
      <h1>دليل التمارين <span class="grad">الشامل</span></h1>
      <p>كل تمارين MaxFit مقسّمة حسب العضلة المستهدفة والأداة والمستوى — اضغط على أي تمرين لعرض التفاصيل كاملة.</p>
      <div class="ex-kpis">
        <div class="ex-kpi"><b>64</b><span>تمرين مصوّر</span></div>
        <div class="ex-kpi"><b>8</b><span>أقسام عضلية</span></div>
        <div class="ex-kpi"><b>2</b><span>مقابض وحزام</span></div>
        <div class="ex-kpi"><b>100%</b><span>شرح تفصيلي</span></div>
      </div>
    </div>

    <div class="card ex-toolbar">
      <div class="ex-search-row">
        <label class="ex-search-wrap" for="exSearch">
          <span class="ex-search-ico" aria-hidden="true">🔍</span>
          <input id="exSearch" type="search" placeholder="ابحث باسم التمرين، العضلة، أو رقم التمرين (مثال: صدر، سكوات، 12)..." autocomplete="off">
          <button type="button" class="ex-search-clear" id="exSearchClear" aria-label="مسح البحث" hidden>✕</button>
        </label>
      </div>

      <div class="ex-cat-bar">
        <div class="filters" id="exFilters" role="tablist" aria-label="أقسام التمارين"></div>
      </div>

      <div class="ex-subfilters">
        <div class="ex-filter-group">
          <span class="ex-fg-label">الأداة:</span>
          <div class="ex-pills" id="exPieceFilters" role="group" aria-label="فلتر الأداة">
            <button type="button" class="sub-chip on" data-piece="all">الكل</button>
            <button type="button" class="sub-chip" data-piece="مقابض">مقابض</button>
            <button type="button" class="sub-chip" data-piece="حزام">حزام</button>
          </div>
        </div>
        <div class="ex-filter-group">
          <span class="ex-fg-label">المستوى:</span>
          <div class="ex-pills" id="exLevelFilters" role="group" aria-label="فلتر المستوى">
            <button type="button" class="sub-chip on" data-level="all">الكل</button>
            <button type="button" class="sub-chip" data-level="1">مبتدئ</button>
            <button type="button" class="sub-chip" data-level="2">متوسط</button>
            <button type="button" class="sub-chip" data-level="3">متقدم</button>
          </div>
        </div>
      </div>
    </div>

    <div class="ex-meta">
      <span id="exCount" aria-live="polite"></span>
      <button type="button" class="link-btn" id="exReset" hidden>إعادة ضبط الفلاتر</button>
    </div>

    <div id="exContainer" class="ex-sections"></div>

    <div class="card empty-ex" id="exEmpty" hidden>
      <div class="empty-ex-ico">🏋️</div>
      <h3>مفيش تمارين مطابقة للبحث ده</h3>
      <p class="muted">جرب تغيّر كلمة البحث أو تعرض كل الأقسام والمستويات.</p>
      <button type="button" class="btn btn-primary btn-sm" id="exEmptyReset">عرض جميع التمارين (64)</button>
    </div>
  </section>

  <!-- ============ ORDER ============ -->
  <section class="view" id="view-order" hidden>
    <div class="page-head">
      <h1>إتمام الطلب</h1>
      <p>املأ البيانات وهنتواصل معاك لتأكيد الطلب. الدفع عند الاستلام.</p>
    </div>
    <div class="card notice" id="orderClosed" hidden></div>
    <div class="card notice notice-bad" id="orderLoadErr" hidden>
      <p>مقدرناش نحمّل صفحة الطلب دلوقتي. اتأكد من النت وجرب تاني.</p>
      <button class="btn btn-primary btn-sm" type="button" id="orderRetry">حاول تاني</button>
    </div>

    <div class="order-layout" id="orderLayout">
      <form class="card form-card" id="orderForm" novalidate autocomplete="on">
        <ol class="form-steps" aria-hidden="true"><li class="on">بياناتك</li><li>العنوان</li><li>التأكيد</li></ol>

        <fieldset class="fs">
          <legend>بياناتك</legend>
          <div class="field">
            <label for="fName">الاسم بالكامل *</label>
            <input id="fName" name="name" type="text" autocomplete="name" maxlength="100" placeholder="مثال: أحمد محمد علي" required>
            <small class="err" data-err="name"></small>
          </div>
          <div class="row-2">
            <div class="field">
              <label for="fPhone">رقم الموبايل *</label>
              <input id="fPhone" name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="16" dir="ltr" placeholder="01xxxxxxxxx" required>
              <small class="err" data-err="phone"></small>
            </div>
            <div class="field">
              <label for="fPhone2">رقم تاني <span class="opt">(اختياري)</span></label>
              <input id="fPhone2" name="phone2" type="tel" inputmode="tel" maxlength="16" dir="ltr" placeholder="لو الأول مقفول">
              <small class="err" data-err="phone2"></small>
            </div>
          </div>
        </fieldset>

        <fieldset class="fs">
          <legend>عنوان التوصيل</legend>
          <div class="field">
            <label for="fGov">المحافظة *</label>
            <select id="fGov" name="governorate_id" required><option value="">جاري التحميل…</option></select>
            <small class="hint-line" id="govNote"></small>
            <small class="err" data-err="governorate"></small>
          </div>
          <div class="field">
            <label for="fAddr">العنوان بالتفصيل *</label>
            <textarea id="fAddr" name="address" rows="3" maxlength="400" autocomplete="street-address" placeholder="المدينة/الحي، اسم الشارع، رقم العمارة، الدور والشقة، وعلامة مميزة جنبك" required></textarea>
            <small class="err" data-err="address"></small>
          </div>
          <div class="field">
            <label for="fNotes">ملاحظات للمندوب <span class="opt">(اختياري)</span></label>
            <textarea id="fNotes" name="notes" rows="2" maxlength="500" placeholder="مثال: الأفضل التوصيل بعد الساعة 5"></textarea>
          </div>
        </fieldset>

        <fieldset class="fs">
          <legend>الكمية</legend>
          <div class="qty-row">
            <div class="qty">
              <button type="button" class="qty-btn" data-qty="-1" aria-label="تقليل الكمية">−</button>
              <input id="fQty" name="quantity" type="number" value="1" min="1" max="10" readonly aria-label="الكمية">
              <button type="button" class="qty-btn" data-qty="1" aria-label="زيادة الكمية">+</button>
            </div>
            <span class="qty-hint" id="qtyHint"></span>
          </div>
          <div class="coupon" id="couponBox" hidden>
            <button type="button" class="link-btn" id="couponToggle">عندك كود خصم؟</button>
            <div class="coupon-row" id="couponRow" hidden>
              <input id="fCoupon" name="coupon" maxlength="30" dir="ltr" placeholder="كود الخصم" autocomplete="off" autocapitalize="characters">
              <button type="button" class="btn btn-ghost btn-sm" id="couponApply">تطبيق</button>
            </div>
            <small class="err" data-err="coupon"></small>
            <small class="ok-line" id="couponOk"></small>
          </div>
        </fieldset>

        <!-- honeypot: hidden from people, bots fill it -->
        <div class="hp" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>

        <div class="form-alert" id="formAlert" role="alert" hidden></div>
        <button class="btn btn-primary btn-lg w-full" type="submit" id="submitBtn">
          <span class="btn-label">تأكيد الطلب · <b id="btnTotal">—</b></span><span class="spinner" aria-hidden="true"></span>
        </button>
        <p class="form-foot">🔒 بياناتك بتتبعت مشفّرة ومش بنشاركها مع حد غير شركة الشحن. هنكلمك نأكد الطلب قبل الشحن.</p>
      </form>

      <aside class="card summary" aria-live="polite">
        <div class="sum-product">
          <img src="assets/img/logo.png" alt="" width="64" height="64">
          <div><b>جهاز MaxFit</b><span>قطعتان: مقابض + حزام</span></div>
        </div>
        <div class="sum-row"><span>سعر القطعة</span><b id="sumPrice">—</b></div>
        <div class="sum-row"><span>الكمية</span><b id="sumQty">1</b></div>
        <div class="sum-row"><span>الشحن</span><b id="sumShip">اختر المحافظة</b></div>
        <div class="sum-row disc" id="sumDiscRow" hidden><span>الخصم</span><b id="sumDisc"></b></div>
        <div class="sum-total"><span>الإجمالي</span><b id="sumTotal">—</b></div>
        <p class="sum-cod">💵 هتدفع المبلغ ده للمندوب لما تستلم</p>
        <ul class="sum-notes">
          <li>الدفع عند الاستلام، مفيش دفع مقدم</li>
          <li>تقدر تعاين الجهاز قبل ما تدفع</li>
          <li>توصيل لحد باب البيت في أسرع وقت</li>
          <li>دليل التمارين الكامل على الموقع</li>
        </ul>
      </aside>
    </div>

    <div class="card success" id="orderSuccess" hidden tabindex="-1">
      <div class="success-ico">✓</div>
      <h2>طلبك وصلنا!</h2>
      <p class="muted" id="okDup" hidden>الطلب ده اتسجل قبل كده، ومش هيتكرر.</p>
      <div class="ok-code">
        <span>رقم الطلب</span>
        <b id="okId" dir="ltr"></b>
        <button class="btn btn-ghost btn-xs" type="button" id="copyCode">نسخ</button>
      </div>
      <div class="ok-grid">
        <div><span>الإجمالي عند الاستلام</span><b id="okTotal"></b></div>
        <div><span>هنكلمك على</span><b id="okPhone" dir="ltr"></b></div>
      </div>
      <ol class="next-steps">
        <li><b>هنكلمك</b> خلال 24 ساعة نأكد العنوان والطلب. خلي موبايلك مفتوح.</li>
        <li><b>بنشحن</b> الجهاز وتقدر تتابع حالته من صفحة «تتبع طلبك» برقم الطلب ورقم موبايلك.</li>
        <li><b>تستلم وتدفع</b> للمندوب بعد ما تعاين الجهاز.</li>
      </ol>
      <div class="success-actions">
        <a class="btn btn-primary" id="okTrack" href="#/track">تتبع طلبك</a>
        <a class="btn btn-wa" id="okWa" href="#" target="_blank" rel="noopener" hidden>كلمنا على واتساب</a>
        <a class="btn btn-ghost" href="#/exercises">ابدأ بدليل التمارين</a>
      </div>
    </div>
  </section>

  <!-- ============ TRACK ============ -->
  <section class="view" id="view-track" hidden>
    <div class="page-head">
      <h1>تتبع طلبك</h1>
      <p>اكتب رقم الطلب ورقم الموبايل اللي طلبت بيه.</p>
    </div>
    <form class="card track-form" id="trackForm" novalidate>
      <div class="field">
        <label for="tCode">رقم الطلب</label>
        <input id="tCode" name="code" maxlength="30" dir="ltr" placeholder="MF-260101-XXXXX" autocomplete="off" autocapitalize="characters" required>
      </div>
      <div class="field">
        <label for="tPhone">رقم الموبايل</label>
        <input id="tPhone" name="phone" type="tel" inputmode="tel" maxlength="16" dir="ltr" placeholder="01xxxxxxxxx" required>
      </div>
      <button class="btn btn-primary" type="submit"><span class="btn-label">تتبع</span><span class="spinner" aria-hidden="true"></span></button>
      <small class="err" id="trackErr" role="alert"></small>
    </form>
    <div class="card track-result" id="trackResult" hidden></div>
  </section>

</main>

<dialog class="ex-modal" id="exModal" aria-labelledby="exModalTitle">
  <div class="ex-modal-inner">
    <button type="button" class="ex-modal-close" id="exModalClose" aria-label="إغلاق">✕</button>
    <div class="ex-modal-media">
      <span class="ex-num" id="exModalNum"></span>
      <img id="exModalImg" src="" alt="">
    </div>
    <div class="ex-modal-body">
      <div class="ex-modal-head">
        <span class="ex-cat-badge" id="exModalCat"></span>
        <h2 id="exModalTitle"></h2>
        <div class="ex-en" id="exModalEn" dir="ltr"></div>
      </div>
      <p class="ex-modal-desc" id="exModalDesc"></p>
      <div class="ex-modal-specs" id="exModalSpecs"></div>
      <div class="ex-modal-actions">
        <div class="ex-modal-nav">
          <button type="button" class="btn btn-ghost btn-sm" id="exModalPrev">→ التمرين السابق</button>
          <button type="button" class="btn btn-ghost btn-sm" id="exModalNext">التمرين التالي ←</button>
        </div>
        <a class="btn btn-primary btn-sm" href="#/order" id="exModalOrder">اطلب الجهاز الآن</a>
      </div>
    </div>
  </div>
</dialog>

<div class="sticky-cta">
  <div class="sc-price"><b><?= $displayPrice ?></b><span>جنيه · قطعتان</span></div>
  <a class="btn btn-primary" href="#/order">اطلب الآن</a>
</div>

<footer class="site-footer">
  <div class="footer-grid">
    <div>
      <a class="logo" href="#/">
        <span class="logo-mark" aria-hidden="true"><img src="assets/img/logo.png" alt=""></span>
        <span class="logo-text">MAX<em>FIT</em></span>
      </a>
      <p class="foot-desc">جهاز مقاومة محمول بقطعتين — جيم كامل في حجم صغير. مصمّم يتحرّك معاك.</p>
    </div>
    <div>
      <h4>روابط</h4>
      <a href="#/">الرئيسية</a>
      <a href="#/exercises">دليل التمارين</a>
      <a href="#/order">اطلب الآن</a>
      <a href="#/track">تتبع طلبك</a>
    </div>
    <div>
      <h4>تواصل معنا</h4>
      <div class="socials">
        <a href="https://facebook.com/eg.maxfit" target="_blank" rel="noopener" aria-label="Facebook">Facebook</a>
        <a href="https://instagram.com/maxfit.eg/" target="_blank" rel="noopener" aria-label="Instagram">Instagram</a>
        <a href="https://tiktok.com/@maxfit.eg" target="_blank" rel="noopener" aria-label="TikTok">TikTok</a>
      </div>
    </div>
  </div>
  <div class="foot-bottom">© <span id="year"></span> MaxFit Egypt — كل الحقوق محفوظة.</div>
</footer>

<script src="assets/data.js?v=<?= $_v('assets/data.js') ?>"></script>
<script>window.MAXFIT_SERVER_CFG = <?= json_encode($store_cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="assets/app.js?v=<?= $_v('assets/app.js') ?>"></script>
</body>
</html>
