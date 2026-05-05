<?php
session_start();
// التأكد من تسجيل الدخول قبل فتح الصفحة
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
require_once 'config.php';

$success_msg = false;

// 1. معالجة إضافة صنف جديد للمخزن (للمدير فقط)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_new_product') {
    $code = $_POST['p_code'];
    $name = $_POST['p_name'];
    $price = floatval($_POST['p_price']);
    
    if(!empty($name) && $price > 0) {
        $stmt = $pdo->prepare("INSERT INTO products (code, name, price) VALUES (?, ?, ?)");
        $stmt->execute([$code, $name, $price]);
        $success_msg = "تم إضافة الصنف ($name) بنجاح!";
    }
}

// 2. معالجة حفظ الفاتورة وطباعتها
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'checkout') {
    $total = floatval($_POST['total_amount']);
    $items_json = $_POST['items_data'];
    $cust_name = !empty($_POST['c_name']) ? $_POST['c_name'] : 'عميل نقدي';
    $cust_phone = $_POST['c_phone'];
    
    if ($total > 0) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("INSERT INTO orders (customer_name, customer_phone, total_amount) VALUES (?, ?, ?)");
            $stmt->execute([$cust_name, $cust_phone, $total]);
            $order_id = $pdo->lastInsertId();

            $items = json_decode($items_json, true);
            foreach ($items as $item) {
                $stmt_item = $pdo->prepare("INSERT INTO order_items (order_id, product_name, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?)");
                $stmt_item->execute([$order_id, $item['name'], $item['qty'], $item['price'], ($item['qty'] * $item['price'])]);
            }
            $pdo->commit();
            
            // فتح نافذة الطباعة المنعزلة للفاتورة فقط
            echo "<script>
                window.open('print.php?id=$order_id', '_blank', 'width=400,height=600');
                window.location.href = 'index.php?success=1&id=$order_id';
            </script>";
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            die("خطأ: " . $e->getMessage());
        }
    }
}

// جلب المنتجات
$products = $pdo->query("SELECT * FROM products ORDER BY id DESC")->fetchAll();
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>خير الشام برو | نظام المبيعات</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700;900&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Cairo', sans-serif; background-color: #f4f7f6; height: 100vh; overflow: hidden; margin: 0; }
        .navbar-custom { background: linear-gradient(135deg, #1a5d1a, #143d14); color: white; padding: 10px 20px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .main-wrapper { display: flex; height: calc(100vh - 62px); }
        .products-section { flex: 2; padding: 20px; overflow-y: auto; background: #f8fafc; }
        .cart-section { flex: 1; background: white; border-right: 1px solid #e2e8f0; display: flex; flex-direction: column; }
        .grid-card { background: white; border-radius: 15px; padding: 15px; border: 1px solid #eee; text-align: center; transition: 0.2s; cursor: pointer; }
        .grid-card:hover { transform: translateY(-5px); border-color: #1a5d1a; box-shadow: 0 5px 15px rgba(0,0,0,0.05); }
        .cart-item { background: #f9fbf9; border-radius: 12px; padding: 12px; margin-bottom: 10px; border: 1px solid #edf2ef; }
        .total-box { font-size: 2rem; font-weight: 900; color: #1a5d1a; }
    </style>
</head>
<body>

    <nav class="navbar-custom d-flex justify-content-between align-items-center">
        <div class="fw-bold fs-4"><i class="bi bi-shop text-warning"></i> خير الشام برو</div>
        <div class="d-flex gap-2">
            <?php if($_SESSION['role'] == 'admin'): ?>
                <a href="users_manage.php" class="btn btn-dark btn-sm rounded-pill px-3"><i class="bi bi-people"></i> الموظفين</a>
                <button class="btn btn-warning btn-sm rounded-pill px-3 fw-bold" data-bs-toggle="modal" data-bs-target="#addProductModal"><i class="bi bi-plus-lg"></i> إضافة صنف</button>
            <?php endif; ?>
            <a href="sales.php" class="btn btn-outline-light btn-sm rounded-pill px-3">السجل</a>
            <a href="logout.php" class="btn btn-danger btn-sm rounded-pill px-3">خروج</a>
        </div>
    </nav>

    <div class="main-wrapper">
        <div class="products-section">
            <?php if(isset($_GET['success'])): ?>
                <div class="alert alert-success rounded-pill text-center fw-bold">تم حفظ الفاتورة رقم #<?= $_GET['id'] ?> بنجاح!</div>
            <?php endif; ?>
            <div class="row g-3">
                <?php foreach($products as $p): ?>
                <div class="col-md-3 col-6">
                    <div class="grid-card" onclick="addToCart('<?= addslashes($p['name']) ?>', <?= $p['price'] ?>)">
                        <div class="fw-bold text-dark mb-1"><?= htmlspecialchars($p['name']) ?></div>
                        <div class="badge bg-success fs-6"><?= number_format($p['price'], 2) ?> €</div>
                    </div>
                </div>
                <?php endforeach; ?>
                <div class="col-md-3 col-6">
                    <div class="grid-card border-dashed bg-light" onclick="addCustomItem()">
                        <div class="text-muted"><i class="bi bi-pencil-square"></i> صنف يدوي</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="cart-section">
            <div class="p-3 border-bottom bg-light">
                <h5 class="fw-bold mb-3">تفاصيل الزبون</h5>
                <input type="text" id="custName" class="form-control form-control-sm mb-2 rounded-pill" placeholder="اسم الزبون الكامل">
                <input type="text" id="custPhone" class="form-control form-control-sm rounded-pill" placeholder="رقم الهاتف">
            </div>
            
            <div class="p-3 flex-grow-1 overflow-y-auto" id="cartList">
                </div>

            <div class="p-3 border-top">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="fw-bold">الإجمالي:</span>
                    <div class="total-box"><span id="displayTotal">0.00</span> €</div>
                </div>
                <form method="POST" id="checkoutForm">
                    <input type="hidden" name="action" value="checkout">
                    <input type="hidden" name="total_amount" id="inputTotal">
                    <input type="hidden" name="items_data" id="inputItems">
                    <input type="hidden" name="c_name" id="inputCustName">
                    <input type="hidden" name="c_phone" id="inputCustPhone">
                    <button type="submit" class="btn btn-success w-100 py-3 rounded-4 fw-bold fs-5 shadow" id="btnConfirm" disabled>
                        تأكيد وطباعة الفاتورة <i class="bi bi-printer"></i>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="addProductModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content rounded-4">
                <form method="POST">
                    <input type="hidden" name="action" value="add_new_product">
                    <div class="modal-header border-0"><h5>إضافة مادة جديدة</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                    <div class="modal-body">
                        <input type="text" name="p_code" class="form-control mb-3" placeholder="رمز المادة">
                        <input type="text" name="p_name" class="form-control mb-3" placeholder="اسم المادة" required>
                        <input type="number" step="0.01" name="p_price" class="form-control" placeholder="السعر الافتراضي" required>
                    </div>
                    <div class="modal-footer border-0">
                        <button type="submit" class="btn btn-success w-100 rounded-pill">حفظ في المخزن</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        let cart = [];

        function addToCart(name, price) {
            let item = cart.find(i => i.name === name);
            if(item) item.qty++;
            else cart.push({name: name, price: price, qty: 1});
            renderCart();
        }

        function addCustomItem() {
            let n = prompt("اسم الصنف اليدوي:");
            let p = prompt("السعر (€):");
            if(n && p) addToCart(n, parseFloat(p));
        }

        function updateItem(idx, field, val) {
            cart[idx][field] = parseFloat(val);
            if(cart[idx].qty <= 0) cart.splice(idx, 1);
            renderCart();
        }

        function renderCart() {
            let html = ''; let total = 0;
            cart.forEach((item, i) => {
                let sub = item.qty * item.price;
                total += sub;
                html += `<div class="cart-item">
                    <div class="fw-bold small mb-1">${item.name}</div>
                    <div class="d-flex gap-1 align-items-center">
                        <input type="number" step="0.5" class="form-control form-control-sm text-center" style="width:60px" value="${item.qty}" onchange="updateItem(${i}, 'qty', this.value)">
                        <input type="number" step="0.01" class="form-control form-control-sm text-center fw-bold text-success" style="width:70px" value="${item.price}" onchange="updateItem(${i}, 'price', this.value)">
                        <div class="ms-auto fw-bold">${sub.toFixed(2)}€</div>
                    </div>
                </div>`;
            });
            document.getElementById('cartList').innerHTML = html || '<p class="text-center text-muted py-5">لا يوجد مواد</p>';
            document.getElementById('displayTotal').innerText = total.toFixed(2);
            document.getElementById('inputTotal').value = total.toFixed(2);
            document.getElementById('inputItems').value = JSON.stringify(cart);
            document.getElementById('btnConfirm').disabled = cart.length === 0;
        }

        document.getElementById('checkoutForm').onsubmit = function() {
            document.getElementById('inputCustName').value = document.getElementById('custName').value;
            document.getElementById('inputCustPhone').value = document.getElementById('custPhone').value;
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>