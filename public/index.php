<?php
session_start();
$cartCount = array_sum($_SESSION['cart'] ?? []);
$flashMsg  = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

require __DIR__ . '/../includes/db.php';

function h(?string $s): string {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

/* ---------- 1. Read Search, Multi-Select Filters, and Sort Inputs ---------- */
$search       = trim($_GET['q'] ?? '');
$catFilters   = array_values(array_filter((array) ($_GET['category'] ?? []), 'is_string'));
$brandFilters = array_values(array_filter((array) ($_GET['brand'] ?? []), 'is_string'));
$tierFilters  = array_values(array_filter((array) ($_GET['tier'] ?? []), 'is_string'));
$sort         = $_GET['sort'] ?? 'default';
$viewAll      = ($_GET['view'] ?? '') === 'all';

// Trigger flat Filtered Results grid if any search, filter, or sort is active
$isFiltering = (
    $search !== '' ||
    !empty($catFilters) ||
    !empty($brandFilters) ||
    !empty($tierFilters) ||
    $sort !== 'default' ||
    $viewAll
);

/* ---------- 2. Load Categories & Brands ---------- */
$categories = $pdo->query(
    'SELECT category_id, name, slug FROM categories ORDER BY category_id'
)->fetchAll(PDO::FETCH_ASSOC);

$brands = $pdo->query(
    "SELECT DISTINCT brand FROM products WHERE brand IS NOT NULL AND brand <> '' ORDER BY brand ASC"
)->fetchAll(PDO::FETCH_COLUMN);

$totalCatalogCount = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();


/* ---------- 3. Build Parameterized Product Query ---------- */
$sql = 'SELECT p.*, c.name AS category_name, c.slug AS category_slug
        FROM products p
        JOIN categories c ON c.category_id = p.category_id
        WHERE 1=1';
$params = [];

if ($search !== '') {
    $sql .= ' AND (p.name ILIKE :q OR p.description ILIKE :q OR p.brand ILIKE :q OR c.name ILIKE :q)';
    $params[':q'] = '%' . $search . '%';
}

if (!empty($catFilters)) {
    $placeholders = [];
    foreach ($catFilters as $i => $val) {
        $key = ":cat_$i";
        $placeholders[] = $key;
        $params[$key] = $val;
    }
    $sql .= ' AND c.slug IN (' . implode(', ', $placeholders) . ')';
}

if (!empty($brandFilters)) {
    $placeholders = [];
    foreach ($brandFilters as $i => $val) {
        $key = ":brand_$i";
        $placeholders[] = $key;
        $params[$key] = $val;
    }
    $sql .= ' AND p.brand IN (' . implode(', ', $placeholders) . ')';
}

if (!empty($tierFilters)) {
    $placeholders = [];
    foreach ($tierFilters as $i => $val) {
        $key = ":tier_$i";
        $placeholders[] = $key;
        $params[$key] = $val;
    }
    $sql .= ' AND p.tier IN (' . implode(', ', $placeholders) . ')';
}

switch ($sort) {
    case 'brand_asc':
        $sql .= ' ORDER BY p.brand ASC, p.name ASC';
        break;
    case 'brand_desc':
        $sql .= ' ORDER BY p.brand DESC, p.name ASC';
        break;
    case 'price_asc':
        $sql .= ' ORDER BY p.price ASC';
        break;
    case 'price_desc':
        $sql .= ' ORDER BY p.price DESC';
        break;
    case 'name_asc':
        $sql .= ' ORDER BY p.name ASC';
        break;
    default:
        $sql .= ' ORDER BY p.category_id ASC, p.product_id ASC';
        break;
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ---------- 4. Group Products by Category for Accordion View ---------- */
$grouped = [];
foreach ($categories as $cat) {
    $grouped[$cat['slug']] = [
        'info'  => $cat,
        'items' => []
    ];
}
foreach ($products as $p) {
    $grouped[$p['category_slug']]['items'][] = $p;
}

/* Category taglines for polished headers */
$categoryDescriptions = [
    'audio'              => 'Dolby Atmos soundbars, bipole surrounds, subwoofers & reference multi-channel theater systems.',
    'projectors-screens' => '2K LED, 4K laser, and IMAX dual-laser cinema projectors bundled with fixed-frame screens.',
    'seating'            => 'Stationary lounge chairs, heated leather recliners with tray tables & 4D haptic motion seats.',
    'concession'         => 'Commercial popcorn machines, butter dispenser, candy displays, slushie & touchscreen drink stations.'
];

/* Helper to render a single product card */
function renderProductCard(array $p): void {
    $img = !empty($p['image']) ? $p['image'] : 'placeholder.png';
    ?>
    <article class="card" id="product-<?= (int) $p['product_id'] ?>">
        <a href="product.php?id=<?= (int) $p['product_id'] ?>" class="card-link">
            <img src="images/products/<?= h($img) ?>" alt="<?= h($p['name']) ?>">
            <h3><?= h($p['name']) ?></h3>
        </a>
        <p class="brand"><?= h($p['brand']) ?> &middot; <?= ucfirst(strtolower($p['tier'])) ?></p>
        <p class="price">$<?= number_format((float) $p['price'], 2) ?></p>
        <p class="stock-label">
            <?= (int) $p['stock'] > 0 ? 'In stock: ' . (int) $p['stock'] : 'Select options for availability' ?>
        </p>

        <?php if ((int) $p['stock'] > 0): ?>
            <form action="cart_action.php" method="POST" class="card-cart-form">
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="product_id" value="<?= (int) $p['product_id'] ?>">
                <input type="hidden" name="qty" value="1">
                <input type="hidden" name="redirect" value="<?= h($_SERVER['REQUEST_URI']) ?>">
                <button type="submit" class="card-add-btn">+ Add to Cart</button>
            </form>
        <?php else: ?>
            <div class="card-cart-form">
                <a href="product.php?id=<?= (int) $p['product_id'] ?>" class="card-options-btn">
                    Select Options &rarr;
                </a>
            </div>
        <?php endif; ?>
    </article>
    <?php
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Screen Room Supply Co. - Home Theater Web Shop</title>
    <link rel="stylesheet" href="css/style.css?v=4">
</head>
<body>
    <a href="cart.php" class="floating-cart-btn">
        <span class="cart-icon">&#128722;</span> Cart <span class="cart-count-pill"><?= $cartCount ?></span>
    </a>

    <?php if ($flashMsg !== ''): ?>
        <div class="cart-flash-toast">
            <?= h($flashMsg) ?> &mdash; <a href="cart.php">View Cart</a>
        </div>
    <?php endif; ?>

    <!-- Centered Logo Header -->
    <header class="site-header">
        <a href="index.php" class="logo-link">
            <img src="images/screen-room-supply-co-title.png" alt="Screen Room Supply Co." class="site-logo">
        </a>
    </header>

    <!-- Welcoming Hero Banner -->
    <section class="hero-banner">
        <div class="hero-content">
            <span class="hero-badge">SCREEN ROOM SUPPLY Co.</span>
            <h1>Build Your Ultimate Home Cinema</h1>
            <p>
                From reference Dolby Atmos surround sound and IMAX dual-laser 4K projection
                to 4D haptic motion sensor theater seating and commercial concession bars! Browse our exotic catalog 
                and find everything you need for premiere night at home.
            </p>
            <div class="hero-actions">
                <a href="index.php#categories-section" class="btn-primary">Explore by Category</a>
                <a href="index.php?view=all#catalog-all" class="btn-secondary">View Entire Catalog (<?= $totalCatalogCount ?? count($products) ?>)</a>
            </div>
        </div>
    </section>

    <!-- Search & Filter Controls -->
    <form method="get" action="index.php" class="filters">
        <div class="search-box">
            <input type="text" name="q" value="<?= h($search) ?>" placeholder="Search products...">
        </div>
        <button type="submit" class="search-btn">Search</button>
        <?php
        $activeFilterCount = count($catFilters) + count($brandFilters) + count($tierFilters);
        ?>
        <details class="dropdown">
            <summary>
                Sorting and filtering<?= $activeFilterCount > 0 ? ' (' . $activeFilterCount . ')' : '' ?>
            </summary>
            <div class="dropdown-menu">
                <fieldset>
                    <legend>Category</legend>
                    <?php foreach ($categories as $cat): ?>
                        <label>
                            <input type="checkbox" name="category[]" value="<?= h($cat['slug']) ?>"
                                <?= in_array($cat['slug'], $catFilters, true) ? 'checked' : '' ?>>
                            <?= h($cat['name']) ?>
                        </label>
                    <?php endforeach; ?>
                </fieldset>

                <fieldset>
                    <legend>Company</legend>
                    <?php foreach ($brands as $b): ?>
                        <label>
                            <input type="checkbox" name="brand[]" value="<?= h($b) ?>"
                                <?= in_array($b, $brandFilters, true) ? 'checked' : '' ?>>
                            <?= h($b) ?>
                        </label>
                    <?php endforeach; ?>
                </fieldset>

                <fieldset>
                    <legend>Tier (Price Range)</legend>
                    <?php
                    $tiers = ['BUDGET' => 'Budget (< $500)', 'MID' => 'Mid ($500-$2,500)', 'PREMIUM' => 'Premium (> $2,500)'];
                    foreach ($tiers as $val => $label):
                    ?>
                        <label>
                            <input type="checkbox" name="tier[]" value="<?= $val ?>"
                                <?= in_array($val, $tierFilters, true) ? 'checked' : '' ?>>
                            <?= $label ?>
                        </label>
                    <?php endforeach; ?>
                </fieldset>

                <fieldset>
                    <legend>Sort by</legend>
                    <select name="sort">
                        <option value="default" <?= $sort === 'default' ? 'selected' : '' ?>>Featured</option>
                        <option value="brand_asc" <?= $sort === 'brand_asc' ? 'selected' : '' ?>>Company Name: A to Z</option>
                        <option value="brand_desc" <?= $sort === 'brand_desc' ? 'selected' : '' ?>>Company Name: Z to A</option>
                        <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
                        <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
                        <option value="name_asc" <?= $sort === 'name_asc' ? 'selected' : '' ?>>Product Name: A to Z</option>
                    </select>
                </fieldset>

                <div class="dropdown-actions">
                    <button type="submit" class="search-btn">Apply</button>
                    <a href="#" id="reset-filters-btn">Reset</a>
                </div>
            </div>
        </details>
    </form>

<main class="catalog-container" id="categories-section">
    <?php if (count($products) === 0): ?>
        <p class="empty">No products matched your search. <a href="index.php">Reset filters</a></p>

    <?php elseif ($isFiltering): ?>
        <!-- Flat "View Entire Catalog" or Filtered Results View -->
        <div class="catalog-topbar" id="catalog-all">
            <div>
                <h2><?= $viewAll && $search === '' && empty($catFilters) && empty($brandFilters) && empty($tierFilters) && $sort === 'default' ? 'Entire Product Catalog' : 'Filtered Results' ?></h2>
                <p class="subtext">Showing <?= count($products) ?> item<?= count($products) === 1 ? '' : 's' ?></p>
            </div>
            <a href="index.php" class="btn-outline">&larr; Back to Category View</a>
        </div>

            <div class="grid">
                <?php foreach ($products as $p): ?>
                    <?php renderProductCard($p); ?>
                <?php endforeach; ?>
            </div>

        <?php else: ?>
            <!-- Collapsible Category Sections -->
            <div class="category-controls">
                <h2>Shop by Category</h2>
                <button type="button" class="btn-outline" id="toggle-all-cats">Expand / Collapse All</button>
            </div>

            <div class="category-accordions">
                <?php foreach ($grouped as $slug => $group): ?>
                    <?php $items = $group['items']; ?>
                    <details class="category-panel" open>
                        <summary class="category-header">
                            <div class="category-title-group">
                                <h3><?= h($group['info']['name']) ?></h3>
                                <p><?= h($categoryDescriptions[$slug] ?? '') ?></p>
                            </div>
                            <div class="category-meta">
                                <span class="item-pill"><?= count($items) ?> items</span>
                                <span class="chevron" aria-hidden="true">&#9662;</span>
                            </div>
                        </summary>

                        <div class="category-body">
                            <div class="grid">
                                <?php foreach ($items as $p): ?>
                                    <?php renderProductCard($p); ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>

        <?php endif; ?>
    </main>

<script>
        // Optional helper button to expand or collapse all category drawers at once
        const toggleBtn = document.getElementById('toggle-all-cats');
        if (toggleBtn) {
            toggleBtn.addEventListener('click', function () {
                const panels = document.querySelectorAll('.category-panel');
                const anyOpen = Array.from(panels).some(p => p.open);
                panels.forEach(p => p.open = !anyOpen);
            });
        }

        // Clear checked filters and sort without reloading the page
        const resetFiltersBtn = document.getElementById('reset-filters-btn');
        if (resetFiltersBtn) {
            resetFiltersBtn.addEventListener('click', function (e) {
                e.preventDefault();

                const dropdown = this.closest('.dropdown');
                if (!dropdown) return;

                dropdown.querySelectorAll('input[type="checkbox"]').forEach(cb => {
                    cb.checked = false;
                });

                const sortSelect = dropdown.querySelector('select[name="sort"]');
                if (sortSelect) {
                    sortSelect.value = 'default';
                }

                const summary = dropdown.querySelector('summary');
                if (summary) {
                    summary.textContent = 'Sorting and filtering';
                }
            });
        }
    </script>

<footer class="site-footer">

<footer class="site-footer">
    <div class="footer-title">&copy; <?= date('Y') ?> SCREEN ROOM SUPPLY CO.</div>
    <div class="footer-details">
        <span>360 Martin Luther King Blvd, Newark, NJ 07102</span>
        <span class="footer-sep">&bull;</span>
        <span>support@screenroomsupply.com</span>
        <span class="footer-sep">&bull;</span>
        <span>(198) 490-2026</span>
        <span class="footer-sep">&bull;</span>
        <a href="admin.php" style="color: #e5c158; text-decoration: none; font-weight: 600;">Admin</a>
    </div>
</footer>
<script src="js/cart.js?v=3">
</script>
<script>
if (window.location.pathname.endsWith('index.php') || window.location.pathname.endsWith('/')) {
    if ('scrollRestoration' in history) {
        history.scrollRestoration = 'manual';
    }

    window.addEventListener('load', () => {
        if (window.location.hash) {
            history.replaceState(null, '', window.location.pathname + window.location.search);
        } else {
            window.scrollTo(0, 0);
        }
    });
    
    // Auto-logout whenever navigating away from admin.php (except when submitting an admin form)
    let isSubmittingAdminForm = false;
    document.querySelectorAll('form').forEach(form => {
        form.addEventListener('submit', () => {
            isSubmittingAdminForm = true;
        });
    });

    window.addEventListener('pagehide', () => {
        if (!isSubmittingAdminForm) {
            const data = new URLSearchParams();
            data.append('action', 'beacon_logout');
            navigator.sendBeacon('admin.php', data);
        }
    });
}
</script>
</body>
</html>
