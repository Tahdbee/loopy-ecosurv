<?php
require_once "includes/config.php";
require_login();
$user = current_user($conn);
require_marketplace_access($user);
$categories = ["Books", "Electronics", "Dorm Items", "Fashion", "Study Supplies", "Other"];
$search = trim($_GET["q"] ?? "");
$category = trim($_GET["category"] ?? "");

$sql = "SELECT p.*, u.full_name seller_name, u.faculty, u.major FROM products p JOIN users u ON p.seller_id = u.id WHERE p.is_sold = 0 AND p.is_blocked = 0 AND p.is_deleted = 0 AND u.is_blocked = 0";
$params = [];
$types = "";
if ($search !== "") {
    $sql .= " AND (p.name LIKE ? OR p.description LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $types .= "ss";
}
if ($category !== "") {
    $sql .= " AND p.category = ?";
    $params[] = $category;
    $types .= "s";
}
$sql .= " ORDER BY p.created_at DESC LIMIT 30";
$stmt = $conn->prepare($sql);
if ($types) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$products = $stmt->get_result();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Marketplace | LOOPLY</title>
    <link rel="stylesheet" href="<?= e(asset_url("assets/css/tailwind.css")) ?>">
    <link rel="stylesheet" href="<?= e(asset_url("assets/css/app.css")) ?>">
</head>
<body class="bg-slate-50 min-h-screen">
<?php include "includes/navbar.php"; ?>
<main class="landing-page mx-auto max-w-7xl p-4">
    <section class="landing-hero scroll-reveal">
        <div class="landing-hero-glow landing-hero-glow-violet" aria-hidden="true"></div>
        <div class="landing-hero-glow landing-hero-glow-orange" aria-hidden="true"></div>
        <div class="landing-hero-copy">
            <p class="landing-eyebrow"><span class="landing-live-dot"></span>The campus marketplace</p>
            <h1>By Students.<br><span>For Students.</span></h1>
            <p class="landing-subtitle">Good finds, good prices, right around campus.</p>
            <div class="landing-hero-actions">
                <a class="landing-cta" href="#marketplace">Find your next favorite <span aria-hidden="true">↘</span></a>
                <span class="landing-social-proof">Made for your campus community</span>
            </div>
            <div class="landing-category-pills" aria-label="Browse popular categories">
                <?php foreach (array_slice($categories, 0, 4) as $cat): ?>
                    <a href="index.php?category=<?= rawurlencode($cat) ?>#marketplace"><?= e($cat) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="landing-hero-art" aria-hidden="true">
            <div class="landing-orbit landing-orbit-one"></div>
            <div class="landing-orbit landing-orbit-two"></div>
            <div class="landing-spark landing-spark-one">✦</div>
            <div class="landing-spark landing-spark-two">✧</div>
            <div class="landing-floating-card landing-floating-card-top"><span>✦</span><div><strong>Finds worth finding</strong><small>Fresh from your campus</small></div></div>
            <div class="landing-bag"><div class="landing-bag-handle"></div><span>looply.</span><i></i></div>
            <div class="landing-floating-card landing-floating-card-bottom"><span>↗</span><div><strong>Your next favorite</strong><small>Could be just a scroll away</small></div></div>
        </div>
        <div class="landing-hero-grain" aria-hidden="true"></div>
    </section>

    <section id="marketplace" class="landing-marketplace scroll-reveal">
        <div class="landing-section-heading">
            <div>
                <p class="landing-section-kicker">A little bit of everything</p>
                <h2>Find something <span>you love.</span></h2>
            </div>
            <p>Explore student listings and discover something useful, delightful, or both.</p>
        </div>
        <div class="landing-search-panel">
            <form class="landing-search-form">
                <label class="landing-search-input">
                    <span aria-hidden="true">⌕</span>
                    <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search your next great find..." aria-label="Search products">
                </label>
                <select name="category" aria-label="Filter by category">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= e($cat) ?>" <?= $category === $cat ? "selected" : "" ?>><?= e($cat) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="landing-filter-button">Explore items <span aria-hidden="true">→</span></button>
            </form>
        </div>
        <div class="landing-products-heading">
            <h2><?= $search !== "" || $category !== "" ? "Your LOOPLY finds" : "Latest student finds" ?></h2>
            <span><?= $products->num_rows ?> <?= $products->num_rows === 1 ? "item" : "items" ?></span>
        </div>
        <?php if ($products->num_rows === 0): ?>
            <div class="landing-empty-state">
                <span aria-hidden="true">✦</span>
                <h3>No finds just yet</h3>
                <p>Try a different search or category. Your next favorite is out there.</p>
                <a href="index.php#marketplace">See all items</a>
            </div>
        <?php else: ?>
            <div id="landingProductGrid" class="landing-product-grid">
                <?php $productIndex = 0; ?>
                <?php while ($row = $products->fetch_assoc()): ?>
                    <article class="product-card landing-product-card scroll-reveal landing-reveal-delay-<?= $productIndex % 4 ?>">
                        <a class="landing-product-image" href="product_detail.php?id=<?= (int)$row["id"] ?>" aria-label="View <?= e($row["name"]) ?>">
                            <img src="<?= e(asset_url($row["image1"])) ?>" alt="<?= e($row["name"]) ?>" loading="lazy">
                            <span class="landing-product-category"><?= e($row["category"]) ?></span>
                            <span class="landing-image-arrow" aria-hidden="true">↗</span>
                        </a>
                        <div class="landing-product-info">
                            <div class="landing-product-title-row">
                                <h3><?= e($row["name"]) ?></h3>
                                <span class="landing-product-spark" aria-hidden="true">✦</span>
                            </div>
                            <p class="landing-product-price">Rp <?= number_format((float)$row["price"], 0, ",", ".") ?></p>
                            <a href="seller_profile.php?id=<?= (int)$row["seller_id"] ?>" class="landing-product-seller"><?= e($row["seller_name"]) ?></a>
                            <p class="landing-product-major"><?= e($row["faculty"]) ?> / <?= e($row["major"]) ?></p>
                            <a href="product_detail.php?id=<?= (int)$row["id"] ?>" class="landing-view-product">Take a closer look <span aria-hidden="true">→</span></a>
                        </div>
                    </article>
                    <?php $productIndex++; ?>
                <?php endwhile; ?>
            </div>
            <div class="landing-load-more-wrap">
                <button type="button" class="landing-load-more" aria-controls="landingProductGrid" hidden>
                    Load more products <span aria-hidden="true">↓</span>
                </button>
            </div>
        <?php endif; ?>
    </section>
</main>
<script nonce="<?= e($cspNonce) ?>">
document.documentElement.classList.add("has-scroll-reveal");

const productGrid = document.getElementById("landingProductGrid");
const productCards = productGrid ? Array.from(productGrid.querySelectorAll(".landing-product-card")) : [];
const loadMoreButton = document.querySelector(".landing-load-more");
const productColumns = productGrid
    ? getComputedStyle(productGrid).gridTemplateColumns.split(/\s+/).filter(Boolean).length
    : 1;
const productsPerLoad = Math.max(1, productColumns * 2);
let visibleProductCount = productsPerLoad;

productCards.slice(visibleProductCount).forEach((card) => card.classList.add("is-load-more-hidden"));

const revealTargets = document.querySelectorAll(".scroll-reveal:not(.is-load-more-hidden)");
let revealObserver = null;
if ("IntersectionObserver" in window) {
    revealObserver = new IntersectionObserver((entries, observer) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add("is-visible");
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.12, rootMargin: "0px 0px -36px 0px" });
    revealTargets.forEach((target) => revealObserver.observe(target));
} else {
    revealTargets.forEach((target) => target.classList.add("is-visible"));
}

if (loadMoreButton && productCards.length > visibleProductCount) {
    loadMoreButton.hidden = false;
    loadMoreButton.addEventListener("click", () => {
        const nextVisibleCount = visibleProductCount + productsPerLoad;
        productCards.slice(visibleProductCount, nextVisibleCount).forEach((card) => {
            card.classList.remove("is-load-more-hidden");
            if (revealObserver) {
                revealObserver.observe(card);
            } else {
                card.classList.add("is-visible");
            }
        });
        visibleProductCount = nextVisibleCount;
        loadMoreButton.hidden = visibleProductCount >= productCards.length;
    });
}

document.querySelectorAll(".landing-view-product").forEach((link) => {
    link.addEventListener("click", (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const card = link.closest(".landing-product-card");
        if (!card || window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
        event.preventDefault();
        card.classList.add("is-selected");
        window.setTimeout(() => { window.location.href = link.href; }, 260);
    });
});
</script>
<?php include "includes/footer.php"; ?>
</body>
</html>
