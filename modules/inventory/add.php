<?php
/**
 * Add Product - Interactive Flow
 * Follows: Product Name -> Product Weight -> Product Categories (Gold, Silver, Diamond, Platinum, Other) -> Product Code Generated -> Added to Inventory
 * Jewellery ERP Management System
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

requireAdmin();

$pageTitle = 'Add Jewellery Product';
$pdo = getDBConnection();
$error = '';
$success = '';

// Load categories & suppliers
$categoriesStmt = $pdo->query("SELECT id, name, metal_type FROM categories WHERE is_active = 1 ORDER BY name ASC");
$categories = $categoriesStmt->fetchAll(PDO::FETCH_ASSOC);

$suppliersStmt = $pdo->query("SELECT id, name, company FROM suppliers WHERE is_active = 1 ORDER BY name ASC");
$suppliers = $suppliersStmt->fetchAll(PDO::FETCH_ASSOC);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid or expired session token.';
    } else {
        $name = trim($_POST['name'] ?? '');
        $metalType = strtolower(trim($_POST['metal_type'] ?? 'gold'));
        if (!in_array($metalType, ['gold', 'silver', 'diamond', 'platinum', 'other'])) {
            $metalType = 'gold';
        }
        $categoryId = (int)($_POST['category_id'] ?? 0);
        
        // If no category selected, pick first category matching metal_type or create fallback
        if ($categoryId <= 0) {
            foreach ($categories as $cat) {
                if (strtolower($cat['metal_type']) === $metalType) {
                    $categoryId = (int)$cat['id'];
                    break;
                }
            }
            if ($categoryId <= 0 && !empty($categories)) {
                $categoryId = (int)$categories[0]['id'];
            }
        }

        $grossWeight = max(0, (float)($_POST['gross_weight'] ?? 0));
        $stoneWeight = max(0, (float)($_POST['stone_weight'] ?? 0));
        $netWeight = max(0, $grossWeight - $stoneWeight);

        $productCode = trim($_POST['product_code'] ?? '');
        $barcode = trim($_POST['barcode'] ?? '');

        // Auto-generate code if empty
        if (empty($productCode)) {
            $prefix = match($metalType) {
                'gold' => 'GLD',
                'silver' => 'SLV',
                'diamond' => 'DMD',
                'platinum' => 'PLT',
                default => 'OTH'
            };
            $stmtMax = $pdo->prepare("SELECT product_code FROM products WHERE product_code LIKE ? ORDER BY id DESC LIMIT 50");
            $stmtMax->execute([$prefix . '-%']);
            $existing = $stmtMax->fetchAll(PDO::FETCH_COLUMN);
            $maxSeq = 0;
            foreach ($existing as $c) {
                if (preg_match('/-(\d+)$/', $c, $m)) {
                    $maxSeq = max($maxSeq, (int)$m[1]);
                }
            }
            $productCode = sprintf('%s-%03d', $prefix, $maxSeq + 1);
        }

        if (empty($barcode)) {
            $metalNum = match($metalType) {
                'gold' => '10',
                'silver' => '20',
                'diamond' => '30',
                'platinum' => '40',
                default => '50'
            };
            $barcode = '890' . $metalNum . rand(10000, 99999);
        }

        $purity = trim($_POST['purity'] ?? '');
        if (empty($purity)) {
            $purity = match($metalType) {
                'gold' => '22K',
                'silver' => '925 Silver',
                'diamond' => '18K Diamond',
                'platinum' => '950 Platinum',
                default => 'Standard'
            };
        }

        $makingType = in_array($_POST['making_charges_type'] ?? '', ['per_gram', 'percentage', 'fixed']) ? $_POST['making_charges_type'] : getSetting('default_making_charges_type', 'per_gram');
        $makingCharges = (float)($_POST['making_charges'] ?? getSetting('default_making_charges_rate', 400.00));
        $stoneCharges = (float)($_POST['stone_charges'] ?? 0);
        $wastagePct = (float)($_POST['wastage_percentage'] ?? 0);
        $purchasePrice = (float)($_POST['purchase_price'] ?? 0);
        $sellingPrice = (float)($_POST['selling_price'] ?? 0);
        $stockQuantity = max(1, (int)($_POST['stock_quantity'] ?? 1));
        $minStockLevel = max(1, (int)($_POST['min_stock_level'] ?? 1));
        $supplierId = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null;
        $description = trim($_POST['description'] ?? '');

        if (empty($name)) {
            $error = 'Please enter Product Name.';
        } elseif ($grossWeight <= 0) {
            $error = 'Please enter a valid Product Weight (greater than 0 grams).';
        } else {
            // Check unique product code
            $checkStmt = $pdo->prepare("SELECT id FROM products WHERE product_code = ?");
            $checkStmt->execute([$productCode]);
            if ($checkStmt->fetch()) {
                // If collision, append random sequence
                $productCode .= '-' . rand(10, 99);
            }

            // Optional image upload (MIME + magic-byte + getimagesize validated)
            $imagePath = '';
            $uploadError = '';
            if (!empty($_FILES['image']['name'])) {
                $allowedImg = [
                    'jpg'  => ['image/jpeg'],
                    'jpeg' => ['image/jpeg'],
                    'png'  => ['image/png'],
                    'webp' => ['image/webp'],
                ];
                $up = handleSecureUpload($_FILES['image'], UPLOAD_DIR . 'products/', $allowedImg, 5242880, 'prod_');
                if ($up['success']) {
                    $imagePath = 'uploads/products/' . $up['filename'];
                } elseif (!empty($up['error'])) {
                    $uploadError = $up['error'];
                }
            }

            if ($uploadError !== '') {
                $error = $uploadError;
            } else {

            // Insert into products table
            $insertStmt = $pdo->prepare("INSERT INTO products (
                product_code, barcode, name, category_id, metal_type, purity,
                gross_weight, net_weight, stone_weight, stone_charges,
                making_charges_type, making_charges, wastage_percentage,
                purchase_price, selling_price, stock_quantity, min_stock_level,
                supplier_id, description, image
            ) VALUES (
                ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?
            )");

            $insertStmt->execute([
                $productCode, $barcode, $name, $categoryId, $metalType, $purity,
                $grossWeight, $netWeight, $stoneWeight, $stoneCharges,
                $makingType, $makingCharges, $wastagePct,
                $purchasePrice, $sellingPrice, $stockQuantity, $minStockLevel,
                $supplierId, $description, $imagePath
            ]);

            $newProductId = $pdo->lastInsertId();

            // Record initial stock transaction
            if ($stockQuantity > 0) {
                $txStmt = $pdo->prepare("INSERT INTO inventory_transactions (
                    product_id, transaction_type, quantity, previous_stock, new_stock, reference_type, notes, created_by
                ) VALUES (?, 'stock_in', ?, 0, ?, 'initial_stock', 'Initial opening stock upon product creation', ?)");
                $txStmt->execute([$newProductId, $stockQuantity, $stockQuantity, getCurrentUserId()]);
            }

            logAudit(getCurrentUserId(), 'create', 'products', $newProductId, null, ['code' => $productCode, 'name' => $name]);

            redirect(url('modules/inventory/index.php?new_id=' . $newProductId), "Product '{$name}' [{$productCode}] successfully added to inventory!");
            }
        }
    }
}

$csrfToken = generateCSRFToken();

include __DIR__ . '/../../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-9 col-xl-8">
        
        <!-- Header -->
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2 mb-3 mb-md-4">
            <div>
                <h4 class="mb-1 fw-bold text-dark d-flex align-items-center gap-2 fs-5 fs-md-4">
                    <span class="badge bg-primary-subtle text-primary rounded-circle p-2" style="font-size: 0.95rem;"><i class="bi bi-plus-lg"></i></span>
                    Add Product to Inventory
                </h4>
                <p class="text-muted fs-sm mb-0">Follow the quick 5-step workflow to register new jewellery items</p>
            </div>
            <a href="<?php echo url('modules/inventory/index.php'); ?>" class="btn btn-outline-secondary btn-sm rounded-pill px-3 align-self-start align-self-sm-center">
                <i class="bi bi-arrow-left me-1"></i> Back to Inventory
            </a>
        </div>

        <?php if ($error): ?>
        <div class="alert alert-danger mb-4 shadow-sm border-0 d-flex align-items-center gap-2">
            <i class="bi bi-exclamation-triangle-fill fs-5"></i>
            <div><?php echo sanitize($error); ?></div>
        </div>
        <?php endif; ?>

        <!-- Visual Flow Tracker -->
        <div class="card mb-3 mb-md-4 border-0 shadow-sm bg-light">
            <div class="card-body py-2 py-md-3 px-3 px-md-4">
                <div class="flow-tracker d-flex align-items-center justify-content-between text-center gap-2 fs-xs fw-bold">
                    <div class="flow-step d-flex align-items-center gap-1 gap-md-2 text-primary flex-shrink-0">
                        <span class="badge rounded-circle bg-primary text-white step-dot">1</span>
                        <span>Name</span>
                    </div>
                    <i class="bi bi-chevron-right text-muted d-none d-sm-inline"></i>
                    <div class="flow-step d-flex align-items-center gap-1 gap-md-2 text-primary flex-shrink-0">
                        <span class="badge rounded-circle bg-primary text-white step-dot">2</span>
                        <span>Weight</span>
                    </div>
                    <i class="bi bi-chevron-right text-muted d-none d-sm-inline"></i>
                    <div class="flow-step d-flex align-items-center gap-1 gap-md-2 text-primary flex-shrink-0">
                        <span class="badge rounded-circle bg-primary text-white step-dot">3</span>
                        <span>Category</span>
                    </div>
                    <i class="bi bi-chevron-right text-muted d-none d-sm-inline"></i>
                    <div class="flow-step d-flex align-items-center gap-1 gap-md-2 text-primary flex-shrink-0">
                        <span class="badge rounded-circle bg-primary text-white step-dot">4</span>
                        <span>Code</span>
                    </div>
                    <i class="bi bi-chevron-right text-muted d-none d-sm-inline"></i>
                    <div class="flow-step d-flex align-items-center gap-1 gap-md-2 text-success flex-shrink-0">
                        <span class="badge rounded-circle bg-success text-white step-dot">5</span>
                        <span>Save</span>
                    </div>
                </div>
            </div>
        </div>

        <form method="POST" action="" enctype="multipart/form-data" id="addProductForm">
            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
            <input type="hidden" name="metal_type" id="selectedMetalType" value="gold">

            <!-- STEP 1: PRODUCT NAME -->
            <div class="card mb-3 shadow-sm border">
                <div class="card-header bg-white py-2 py-md-3 px-3 px-md-4 border-bottom d-flex align-items-center gap-2">
                    <span class="badge bg-primary rounded-circle step-dot">1</span>
                    <h6 class="mb-0 fw-bold text-dark">Product Name</h6>
                </div>
                <div class="card-body p-3 p-md-4">
                    <label class="form-label fw-semibold text-secondary">Enter Jewellery Product Name / Title <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-lg fw-semibold" name="name" id="productNameInput" required placeholder="e.g. Floral 22K Gold Ring, Peacock Jhumka, Silver Payal" value="<?php echo sanitize($_POST['name'] ?? ''); ?>" autofocus>
                    
                    <!-- Quick Name Tags / Chips -->
                    <div class="d-flex flex-wrap gap-2 mt-3 align-items-center">
                        <small class="text-muted fw-semibold me-1 w-100 w-sm-auto"><i class="bi bi-lightning-charge text-warning"></i> Quick Select:</small>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill quick-name-btn" onclick="quickAppendName('Ring')">+ Ring</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill quick-name-btn" onclick="quickAppendName('Necklace')">+ Necklace</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill quick-name-btn" onclick="quickAppendName('Bangle')">+ Bangle</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill quick-name-btn" onclick="quickAppendName('Earrings')">+ Earrings</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill quick-name-btn" onclick="quickAppendName('Chain')">+ Chain</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill quick-name-btn" onclick="quickAppendName('Pendant')">+ Pendant</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill quick-name-btn" onclick="quickAppendName('Bracelet')">+ Bracelet</button>
                    </div>
                </div>
            </div>

            <!-- STEP 2: PRODUCT WEIGHT -->
            <div class="card mb-3 shadow-sm border">
                <div class="card-header bg-white py-2 py-md-3 px-3 px-md-4 border-bottom d-flex align-items-center gap-2">
                    <span class="badge bg-primary rounded-circle step-dot">2</span>
                    <h6 class="mb-0 fw-bold text-dark">Product Weight</h6>
                </div>
                <div class="card-body p-3 p-md-4">
                    <div class="row g-2 g-md-3">
                        <div class="col-6 col-md-5">
                            <label class="form-label fw-semibold text-secondary fs-sm">Gross Weight <span class="text-danger">*</span></label>
                            <div class="input-group input-group-lg">
                                <input type="number" step="0.001" min="0.001" inputmode="decimal" class="form-control fw-bold text-primary" name="gross_weight" id="grossWeightInput" required placeholder="0.000" value="<?php echo sanitize($_POST['gross_weight'] ?? ''); ?>" oninput="recalcWeights()">
                                <span class="input-group-text bg-light fw-semibold px-2 px-md-3">g</span>
                            </div>
                            <small class="text-muted fs-xs d-block mt-1">Total scale weight</small>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label fw-semibold text-secondary fs-sm">Stone / Bead Wt</label>
                            <div class="input-group input-group-lg">
                                <input type="number" step="0.001" min="0" inputmode="decimal" class="form-control text-muted" name="stone_weight" id="stoneWeightInput" placeholder="0.000" value="<?php echo sanitize($_POST['stone_weight'] ?? '0.000'); ?>" oninput="recalcWeights()">
                                <span class="input-group-text bg-light text-muted px-2 px-md-3">g</span>
                            </div>
                            <small class="text-muted fs-xs d-block mt-1">Deducted from gross</small>
                        </div>
                        <div class="col-12 col-md-3">
                            <label class="form-label fw-semibold text-secondary fs-sm">Net Metal Weight</label>
                            <div class="p-2 border rounded-3 bg-light text-center d-flex flex-row flex-md-column justify-content-between justify-content-md-center align-items-center px-3 px-md-2" style="min-height: 48px;">
                                <small class="text-muted fs-xs d-md-none">Pure billing weight</small>
                                <div class="fs-4 fw-bold text-success" id="netWeightDisplay">0.000 g</div>
                                <small class="text-muted fs-xs d-none d-md-block">Pure billing weight</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- STEP 3: PRODUCT CATEGORIES (Gold, Silver, Diamond, Platinum, Other) -->
            <div class="card mb-3 shadow-sm border">
                <div class="card-header bg-white py-2 py-md-3 px-3 px-md-4 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-primary rounded-circle step-dot">3</span>
                        <h6 class="mb-0 fw-bold text-dark">Product Categories</h6>
                    </div>
                    <span class="badge bg-secondary-subtle text-secondary px-2 px-md-3 py-1 rounded-pill fs-xs">Select 1 Category</span>
                </div>
                <div class="card-body p-3 p-md-4">
                    <!-- 5 Category Cards -->
                    <div class="row g-2 g-md-3 mb-3 mb-md-4" id="metalCategoryCards">
                        
                        <!-- Gold -->
                        <div class="col-4 col-md">
                            <div class="category-card border rounded-3 p-2 p-md-3 text-center cursor-pointer transition active h-100" data-metal="gold" onclick="selectMetalCategory('gold', this)" style="border-width: 2px !important; border-color: #f59e0b !important; background-color: #fffbeb;">
                                <div class="mb-1 mb-md-2 fs-3 fs-md-2 text-warning"><i class="bi bi-gem"></i></div>
                                <div class="fw-bold text-dark small">Gold</div>
                                <small class="text-muted d-block fs-xs">22K / 24K / 18K</small>
                            </div>
                        </div>

                        <!-- Silver -->
                        <div class="col-4 col-md">
                            <div class="category-card border rounded-3 p-2 p-md-3 text-center cursor-pointer transition h-100" data-metal="silver" onclick="selectMetalCategory('silver', this)" style="border-width: 2px !important; border-color: #e2e8f0;">
                                <div class="mb-1 mb-md-2 fs-3 fs-md-2 text-secondary"><i class="bi bi-stars"></i></div>
                                <div class="fw-bold text-dark small">Silver</div>
                                <small class="text-muted d-block fs-xs">925 / 999</small>
                            </div>
                        </div>

                        <!-- Diamond -->
                        <div class="col-4 col-md">
                            <div class="category-card border rounded-3 p-2 p-md-3 text-center cursor-pointer transition h-100" data-metal="diamond" onclick="selectMetalCategory('diamond', this)" style="border-width: 2px !important; border-color: #e2e8f0;">
                                <div class="mb-1 mb-md-2 fs-3 fs-md-2 text-info"><i class="bi bi-suit-diamond-fill"></i></div>
                                <div class="fw-bold text-dark small">Diamond</div>
                                <small class="text-muted d-block fs-xs">Real &amp; Solitaire</small>
                            </div>
                        </div>

                        <!-- Platinum -->
                        <div class="col-6 col-md">
                            <div class="category-card border rounded-3 p-2 p-md-3 text-center cursor-pointer transition h-100" data-metal="platinum" onclick="selectMetalCategory('platinum', this)" style="border-width: 2px !important; border-color: #e2e8f0;">
                                <div class="mb-1 mb-md-2 fs-3 fs-md-2 text-primary"><i class="bi bi-shield-check"></i></div>
                                <div class="fw-bold text-dark small">Platinum</div>
                                <small class="text-muted d-block fs-xs">950 Pure</small>
                            </div>
                        </div>

                        <!-- Other -->
                        <div class="col-6 col-md">
                            <div class="category-card border rounded-3 p-2 p-md-3 text-center cursor-pointer transition h-100" data-metal="other" onclick="selectMetalCategory('other', this)" style="border-width: 2px !important; border-color: #e2e8f0;">
                                <div class="mb-1 mb-md-2 fs-3 fs-md-2 text-dark"><i class="bi bi-box-seam"></i></div>
                                <div class="fw-bold text-dark small">Other</div>
                                <small class="text-muted d-block fs-xs">Mixed / Alloy</small>
                            </div>
                        </div>
                    </div>

                    <!-- Sub-category & Purity selector row -->
                    <div class="row g-2 g-md-3 pt-3 border-top">
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold text-secondary">Subcategory / Type <span class="text-danger">*</span></label>
                            <select class="form-select form-select-lg-mobile" name="category_id" id="subcategorySelect" required onchange="triggerCodeGeneration()">
                                <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo $cat['id']; ?>" data-metal="<?php echo strtolower($cat['metal_type']); ?>" <?php echo strtolower($cat['metal_type']) === 'gold' ? '' : 'style="display:none;"'; ?>>
                                    <?php echo sanitize($cat['name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold text-secondary">Purity Grade</label>
                            <select class="form-select form-select-lg-mobile" name="purity" id="puritySelect">
                                <option value="22K" selected>22K (916 Hallmarked)</option>
                                <option value="24K">24K (999 Pure)</option>
                                <option value="18K">18K (750)</option>
                                <option value="14K">14K (585)</option>
                                <option value="999 Silver">999 Fine Silver</option>
                                <option value="925 Silver">925 Sterling Silver</option>
                                <option value="950 Platinum">950 Platinum</option>
                                <option value="Standard">Standard / Imitation</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- STEP 4: PRODUCT CODE GENERATED -->
            <div class="card mb-3 mb-md-4 shadow-sm border" style="background: linear-gradient(to right, #f8fafc, #eff6ff);">
                <div class="card-header bg-white py-2 py-md-3 px-3 px-md-4 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-primary rounded-circle step-dot">4</span>
                        <h6 class="mb-0 fw-bold text-dark">Product Code Generated</h6>
                    </div>
                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 px-md-3 py-1 rounded-pill fs-xs">
                        <i class="bi bi-check-circle-fill me-1"></i> Auto-Generated Code
                    </span>
                </div>
                <div class="card-body p-3 p-md-4">
                    <div class="row g-3 align-items-center">
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold text-secondary">Product Code (SKU)</label>
                            <div class="input-group input-group-lg">
                                <span class="input-group-text bg-white text-primary px-2 px-md-3"><i class="bi bi-qr-code"></i></span>
                                <input type="text" class="form-control fw-bold font-monospace text-primary" name="product_code" id="productCodeInput" required readonly value="GLD-001">
                                <button type="button" class="btn btn-outline-secondary px-2 px-md-3" onclick="triggerCodeGeneration()" title="Regenerate Code">
                                    <i class="bi bi-arrow-clockwise"></i>
                                </button>
                                <button type="button" class="btn btn-outline-secondary px-2 px-md-3" onclick="enableCodeEdit()" title="Edit Manually">
                                    <i class="bi bi-pencil"></i>
                                </button>
                            </div>
                            <small class="text-muted fs-xs">Automatically assigned based on metal category &amp; sequence.</small>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold text-secondary">Barcode / Scanner Gun Tag</label>
                            <div class="input-group input-group-lg">
                                <span class="input-group-text bg-white text-secondary px-2 px-md-3"><i class="bi bi-upc-scan"></i></span>
                                <input type="text" class="form-control font-monospace" name="barcode" id="barcodeInput" value="8901000001">
                            </div>
                            <small class="text-muted fs-xs">Used for optical barcode / QR reader scanners.</small>
                        </div>
                    </div>
                </div>
            </div>

            <!-- OPTIONAL DETAILS ACCORDION (Making Charges, Stock, etc.) -->
            <div class="accordion mb-3 mb-md-4 shadow-sm" id="optionalDetailsAccordion">
                <div class="accordion-item border rounded-3 overflow-hidden">
                    <h2 class="accordion-header" id="headingOptional">
                        <button class="accordion-button collapsed py-3 px-3 px-md-4 bg-light text-dark fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseOptional" aria-expanded="false" aria-controls="collapseOptional">
                            <i class="bi bi-sliders me-2 text-primary"></i> Optional Details (Making Charges, Stock Qty, Karigar)
                        </button>
                    </h2>
                    <div id="collapseOptional" class="accordion-collapse collapse" aria-labelledby="headingOptional" data-bs-parent="#optionalDetailsAccordion">
                        <div class="accordion-body p-3 p-md-4 bg-white">
                            <div class="row g-3">
                                <div class="col-12 col-md-4">
                                    <label class="form-label">Making Charges Type</label>
                                    <?php $initMakingType = getSetting('gold_making_charges_type', getSetting('default_making_charges_type', 'per_gram')); ?>
                                    <select class="form-select form-select-lg-mobile" name="making_charges_type" id="making_charges_type">
                                        <option value="per_gram" <?php echo $initMakingType === 'per_gram' ? 'selected' : ''; ?>>Per Gram (₹ / g)</option>
                                        <option value="percentage" <?php echo $initMakingType === 'percentage' ? 'selected' : ''; ?>>Percentage (%)</option>
                                        <option value="fixed" <?php echo $initMakingType === 'fixed' ? 'selected' : ''; ?>>Fixed Amount (₹)</option>
                                    </select>
                                </div>
                                <div class="col-6 col-md-4">
                                    <label class="form-label">Making Charges Value</label>
                                    <?php $initMakingRate = getSetting('gold_making_charges_rate', getSetting('default_making_charges_rate', '400.00')); ?>
                                    <input type="number" step="0.01" inputmode="decimal" class="form-control form-control-lg-mobile fw-bold" name="making_charges" id="making_charges" value="<?php echo sanitize($initMakingRate); ?>" placeholder="400.00">
                                </div>
                                <div class="col-6 col-md-4">
                                    <label class="form-label">Initial Stock Qty</label>
                                    <input type="number" min="1" step="1" inputmode="numeric" class="form-control form-control-lg-mobile fw-bold" name="stock_quantity" value="1">
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label">Supplier / Karigar</label>
                                    <select class="form-select form-select-lg-mobile" name="supplier_id">
                                        <option value="">Select Supplier (Optional)</option>
                                        <?php foreach ($suppliers as $s): ?>
                                        <option value="<?php echo $s['id']; ?>">
                                            <?php echo sanitize($s['company'] ?: $s['name']); ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12 col-md-8">
                                    <label class="form-label">Description / HUID / Hallmark Note</label>
                                    <input type="text" class="form-control form-control-lg-mobile" name="description" placeholder="e.g. BIS Hallmarked HUID 6-digit inscribed, crafted in Rajkot">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- STEP 5: ADD TO INVENTORY ACTION -->
            <div class="card border-0 shadow-sm p-3 p-md-4 bg-white text-center mb-4 mb-md-5">
                <div class="d-flex flex-column flex-md-row align-items-stretch align-items-md-center justify-content-between gap-3">
                    <div class="text-start">
                        <h6 class="mb-1 fw-bold text-dark d-flex align-items-center gap-2">
                            <span class="badge bg-success rounded-circle" style="width: 22px; height: 22px; line-height: 22px; padding: 0;">5</span>
                            Ready to Add Product
                        </h6>
                        <p class="text-muted fs-xs mb-0">Item will be registered in inventory with unique code and available immediately for POS billing.</p>
                    </div>
                    <div class="d-flex flex-column-reverse flex-sm-row gap-2">
                        <a href="<?php echo url('modules/inventory/index.php'); ?>" class="btn btn-outline-secondary px-4 py-2 rounded-pill w-100 w-sm-auto">
                            Cancel
                        </a>
                        <button type="submit" class="btn btn-success btn-lg px-4 px-md-5 py-2 rounded-pill fw-bold shadow-sm d-inline-flex align-items-center justify-content-center gap-2 w-100 w-sm-auto">
                            <i class="bi bi-box-arrow-in-down fs-5"></i>
                            <span>Add Product to Inventory</span>
                        </button>
                    </div>
                </div>
            </div>

        </form>
    </div>
</div>

<script>
// Recalculate Net Weight
function recalcWeights() {
    const gross = parseFloat(document.getElementById('grossWeightInput').value) || 0;
    const stone = parseFloat(document.getElementById('stoneWeightInput').value) || 0;
    const net = Math.max(0, gross - stone);
    document.getElementById('netWeightDisplay').innerText = net.toFixed(3) + ' g';
}

// Quick append to name
function quickAppendName(word) {
    const input = document.getElementById('productNameInput');
    const cur = input.value.trim();
    if (!cur) {
        const metal = document.getElementById('selectedMetalType').value;
        const metalName = metal.charAt(0).toUpperCase() + metal.slice(1);
        input.value = metalName + ' ' + word;
    } else if (!cur.toLowerCase().includes(word.toLowerCase())) {
        input.value = cur + ' ' + word;
    }
    input.focus();
}

// Metal category card click handler
function selectMetalCategory(metal, cardEl) {
    document.getElementById('selectedMetalType').value = metal;

    // Update active styles on cards
    document.querySelectorAll('.category-card').forEach(c => {
        c.classList.remove('active');
        c.style.backgroundColor = '#ffffff';
        c.style.borderColor = '#e2e8f0';
    });

    cardEl.classList.add('active');
    const colorMap = {
        'gold': { border: '#f59e0b', bg: '#fffbeb' },
        'silver': { border: '#64748b', bg: '#f8fafc' },
        'diamond': { border: '#06b6d4', bg: '#ecfeff' },
        'platinum': { border: '#3b82f6', bg: '#eff6ff' },
        'other': { border: '#8b5cf6', bg: '#f5f3ff' }
    };
    const c = colorMap[metal] || { border: '#3b82f6', bg: '#eff6ff' };
    cardEl.style.borderColor = c.border;
    cardEl.style.backgroundColor = c.bg;

    // Filter subcategories dropdown
    const select = document.getElementById('subcategorySelect');
    let firstValid = null;
    Array.from(select.options).forEach(opt => {
        const optMetal = opt.getAttribute('data-metal');
        if (optMetal === metal) {
            opt.style.display = '';
            opt.disabled = false;
            if (!firstValid) firstValid = opt.value;
        } else {
            opt.style.display = 'none';
            opt.disabled = true;
        }
    });

    if (firstValid) {
        select.value = firstValid;
    }

    // Adjust default purity
    const puritySelect = document.getElementById('puritySelect');
    if (metal === 'gold') puritySelect.value = '22K';
    else if (metal === 'silver') puritySelect.value = '925 Silver';
    else if (metal === 'diamond') puritySelect.value = '18K';
    else if (metal === 'platinum') puritySelect.value = '950 Platinum';
    else puritySelect.value = 'Standard';

    // Auto-update working charges from Admin Settings
    const metalDefaults = {
        'gold': { type: '<?php echo getSetting('gold_making_charges_type', 'per_gram'); ?>', rate: '<?php echo getSetting('gold_making_charges_rate', '400.00'); ?>' },
        'silver': { type: '<?php echo getSetting('silver_making_charges_type', 'per_gram'); ?>', rate: '<?php echo getSetting('silver_making_charges_rate', '25.00'); ?>' },
        'platinum': { type: '<?php echo getSetting('platinum_making_charges_type', 'per_gram'); ?>', rate: '<?php echo getSetting('platinum_making_charges_rate', '750.00'); ?>' },
        'diamond': { type: '<?php echo getSetting('gold_making_charges_type', 'per_gram'); ?>', rate: '<?php echo getSetting('gold_making_charges_rate', '400.00'); ?>' },
        'other': { type: '<?php echo getSetting('default_making_charges_type', 'per_gram'); ?>', rate: '<?php echo getSetting('default_making_charges_rate', '400.00'); ?>' }
    };
    if (metalDefaults[metal]) {
        const typeEl = document.getElementById('making_charges_type');
        const rateEl = document.getElementById('making_charges');
        if (typeEl && rateEl) {
            typeEl.value = metalDefaults[metal].type;
            rateEl.value = metalDefaults[metal].rate;
        }
    }

    // Trigger code generation
    triggerCodeGeneration();
}

// Trigger AJAX code generation
function triggerCodeGeneration() {
    const metal = document.getElementById('selectedMetalType').value;
    const subcatSelect = document.getElementById('subcategorySelect');
    const subcatText = subcatSelect.selectedOptions[0]?.text || '';

    fetch(`<?php echo url('modules/inventory/ajax_generate_code.php'); ?>?metal=${encodeURIComponent(metal)}&subcat=${encodeURIComponent(subcatText)}`)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                document.getElementById('productCodeInput').value = data.product_code;
                document.getElementById('barcodeInput').value = data.barcode;
            }
        })
        .catch(err => {
            console.warn('Code gen fallback:', err);
            // Fallback code
            const prefix = metal.toUpperCase().substring(0, 3);
            const rnd = Math.floor(Math.random() * 900) + 100;
            document.getElementById('productCodeInput').value = `${prefix}-${rnd}`;
        });
}

function enableCodeEdit() {
    const inp = document.getElementById('productCodeInput');
    inp.removeAttribute('readonly');
    inp.focus();
    inp.select();
}

// Run code generation and initial category selection on page load
document.addEventListener('DOMContentLoaded', () => {
    const goldCard = document.querySelector('.category-card[data-metal="gold"]');
    if (goldCard) {
        selectMetalCategory('gold', goldCard);
    } else {
        triggerCodeGeneration();
    }
});
</script>

<style>
.step-dot {
    width: 24px;
    height: 24px;
    line-height: 24px;
    padding: 0;
    flex-shrink: 0;
}
.category-card {
    cursor: pointer;
    transition: all 0.2s ease-in-out;
}
.category-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.06);
}
.cursor-pointer {
    cursor: pointer;
}
.quick-name-btn {
    padding: 0.35rem 0.75rem;
    font-size: 0.8rem;
}
@media (max-width: 767.98px) {
    .flow-tracker {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        scrollbar-width: none;
    }
    .flow-tracker::-webkit-scrollbar {
        display: none;
    }
    .form-control-lg-mobile,
    .form-select-lg-mobile {
        min-height: 44px;
        font-size: 1rem;
    }
    .input-group-lg > .form-control,
    .input-group-lg > .input-group-text,
    .input-group-lg > .btn {
        font-size: 1rem;
        padding-top: 0.55rem;
        padding-bottom: 0.55rem;
    }
    .quick-name-btn {
        padding: 0.45rem 0.85rem;
        font-size: 0.85rem;
    }
}
</style>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
