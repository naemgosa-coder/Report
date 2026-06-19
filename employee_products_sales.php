<?php
session_start();
include 'db.php';

// ✅ ตรวจสอบสิทธิ์ผู้บริหาร
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') != 'admin') {
    header('Location: login.php');
    exit();
}

// รับ user_id
$user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
if ($user_id <= 0) {
    die('ไม่พบข้อมูลผู้ใช้งานที่ต้องการดูรายงาน');
}

// ดึงชื่อพนักงาน
$stmtUser = $conn->prepare("SELECT username FROM users WHERE id = ?");
$stmtUser->bind_param("i", $user_id);
$stmtUser->execute();
$stmtUser->bind_result($employee_name);
$stmtUser->fetch();
$stmtUser->close();

if (!$employee_name) $employee_name = "ไม่ทราบชื่อพนักงาน";

// ------------------------------
// 1) ดึงรายการปีทั้งหมดของพนักงานคนนี้
// ------------------------------
$years = [];
$stmtYears = $conn->prepare("SELECT DISTINCT year FROM sales WHERE user_id = ? ORDER BY year ASC");
$stmtYears->bind_param("i", $user_id);
$stmtYears->execute();
$res = $stmtYears->get_result();
while ($row = $res->fetch_assoc()) {
    $years[] = (int)$row['year'];
}
$stmtYears->close();

if (empty($years)) {
    $conn->close();
    die('พนักงานคนนี้ยังไม่มีข้อมูลยอดขาย');
}

// ------------------------------
// ✅ 2+3) ดึงยอดขาย "สินค้าทั้งหมด" แยกปี x สินค้า (เพื่อทำกราฟเปรียบเทียบ)
// ------------------------------
$rawByYearProduct = [];
foreach ($years as $y) {
    $rawByYearProduct[$y] = []; // year => [product => total]
}

$productSumAll = []; // product => sum all years (ใช้ sort)
$productsSet = [];   // เก็บชื่อสินค้า

$sqlAll = "
    SELECT year, product, SUM(amount) AS total_amount
    FROM sales
    WHERE user_id = ?
    GROUP BY year, product
";
$stmtAll = $conn->prepare($sqlAll);
$stmtAll->bind_param("i", $user_id);
$stmtAll->execute();
$resAll = $stmtAll->get_result();

while ($row = $resAll->fetch_assoc()) {
    $y   = (int)$row['year'];
    $p   = (string)$row['product'];
    $val = (float)($row['total_amount'] ?? 0);

    if (!isset($rawByYearProduct[$y])) {
        $rawByYearProduct[$y] = [];
        $years[] = $y;
    }

    $rawByYearProduct[$y][$p] = $val;
    $productsSet[$p] = true;

    if (!isset($productSumAll[$p])) $productSumAll[$p] = 0.0;
    $productSumAll[$p] += $val;
}
$stmtAll->close();

sort($years);

if (empty($productSumAll)) {
    $conn->close();
    die('พนักงานคนนี้ยังไม่มีข้อมูลยอดขายสินค้า');
}

// เรียงสินค้า: ยอดรวมทุกปีมาก -> น้อย
arsort($productSumAll);
$products = array_keys($productSumAll);

// ✅ สินค้าขายดีสุด / ขายน้อยสุด (จากยอดรวมทุกปี)
$best_product = '-';
$best_product_amount = 0.0;

$worst_product = '-';
$worst_product_amount = 0.0;

if (!empty($productSumAll)) {
    reset($productSumAll);
    $best_product = (string) key($productSumAll);
    $best_product_amount = (float) current($productSumAll);

    end($productSumAll);
    $worst_product = (string) key($productSumAll);
    $worst_product_amount = (float) current($productSumAll);

    reset($productSumAll);
}

// สร้าง dataByYear ให้ตรงกับลำดับ $products
$dataByYear = [];
foreach ($years as $y) {
    $dataByYear[$y] = [];
    foreach ($products as $p) {
        $dataByYear[$y][] = (float)($rawByYearProduct[$y][$p] ?? 0);
    }
}

// ------------------------------
// ✅ สรุปการ์ดด้านบน: all time / best year / avg per year
// ------------------------------
$all_time_total = 0.0;
$year_count = count($years);

$best_year = null;
$best_year_amount = 0.0;

$worst_year = null;
$worst_year_amount = null; // ใช้ null เพื่อให้ปีแรกเซ็ตได้

$sqlYearTotals = "
  SELECT year, SUM(amount) AS total_amount
  FROM sales
  WHERE user_id = ?
  GROUP BY year
";
$stmtYearTotals = $conn->prepare($sqlYearTotals);
$stmtYearTotals->bind_param("i", $user_id);
$stmtYearTotals->execute();
$resYT = $stmtYearTotals->get_result();

while ($row = $resYT->fetch_assoc()) {
    $y   = (int)$row['year'];
    $sum = (float)($row['total_amount'] ?? 0);

    $all_time_total += $sum;

    // ปีที่ยอดขายสูงสุด
    if ($best_year === null || $sum > $best_year_amount) {
        $best_year = $y;
        $best_year_amount = $sum;
    }

    // ✅ ปีที่ยอดขายน้อยสุด
    if ($worst_year_amount === null || $sum < $worst_year_amount) {
        $worst_year = $y;
        $worst_year_amount = $sum;
    }
}
$stmtYearTotals->close();

$conn->close();
?>

<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>ยอดขายสินค้า (เปรียบเทียบทุกปี) | <?= htmlspecialchars($employee_name) ?></title>

    <!-- Bootstrap 5.3 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        /* ให้เลื่อนแนวนอนได้ถ้าสินค้าเยอะ */
        .chart-wrap {
            position: relative;
            height: 60vh;
            width: 100%;
            overflow-x: auto;
        }

        .chart-wrap canvas {
            min-width: 900px;
        }

        .stat-card {
            border-radius: 14px;
        }

        .stat-label {
            font-size: .9rem;
            color: #6c757d;
        }

        .stat-value {
            font-size: 1.6rem;
            font-weight: 800;
            line-height: 1.1;
        }
    </style>
</head>

<body>
    <?php include 'topnavbar.php'; ?>

    <div class="container mt-4 mb-5">
        <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3">
            <div>
                <h4 class="mb-0">กราฟยอดขายสินค้า (เปรียบเทียบทุกปี)</h4>
                <div class="text-muted small">
                    พนักงาน: <?= htmlspecialchars($employee_name) ?> (ID: <?= (int)$user_id ?>)
                </div>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-outline-secondary btn-sm" type="button" onclick="history.back()">
                    <i class="fas fa-arrow-left me-1"></i> กลับ
                </button>
            </div>
        </div>

        <!-- การ์ดสรุปด้านบน -->
        <div class="row g-3 mb-4">
            <div class="col-12 col-md-4">
                <div class="card stat-card shadow-sm h-100">
                    <div class="card-body">
                        <div class="stat-label mb-1">ยอดขายรวมทุกปี</div>
                        <div class="stat-value text-primary">
                            <?= number_format($all_time_total, 2) ?> <span class="fs-6">บาท</span>
                        </div>
                        <div class="text-muted small mt-1">
                            รวมจาก <?= (int)$year_count ?> ปี
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-md-4">
                <div class="card stat-card shadow-sm h-100">
                    <div class="card-body">
                        <div class="stat-label mb-1">สินค้าที่ขายดีสุด</div>
                        <div class="stat-value text-success">
                            <?= htmlspecialchars($best_product) ?>
                        </div>
                        <div class="text-muted small mt-1">
                            <?= $best_product !== '-' ? number_format($best_product_amount, 2) . ' บาท' : 'ยังไม่มียอดขาย' ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-md-4">
                <div class="card stat-card shadow-sm h-100">
                    <div class="card-body">
                        <div class="stat-label mb-1">สินค้าที่ขายน้อยสุด</div>
                        <div class="stat-value text-danger">
                            <?= htmlspecialchars($worst_product) ?>
                        </div>
                        <div class="text-muted small mt-1">
                            <?= $worst_product !== '-' ? number_format($worst_product_amount, 2) . ' บาท' : 'ยังไม่มียอดขาย' ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- มีแค่กราฟเดียว -->
        <div class="card shadow mb-4 position-relative">
            <button type="button" class="btn btn-sm btn-outline-primary position-absolute"
                style="top: 10px; right: 10px; z-index: 10;"
                onclick="showFullScreenChart('productsCompareAllYearsChart')">
                <i class="fas fa-expand"></i> ขยาย
            </button>

            <div class="card-body">
                <h5 class="card-title text-center">
                    ยอดขายสินค้าทั้งหมด (เปรียบเทียบปี <?= htmlspecialchars(min($years)) ?> - <?= htmlspecialchars(max($years)) ?>)
                </h5>

                <div class="chart-wrap">
                    <canvas id="productsCompareAllYearsChart"></canvas>
                </div>

                <div class="text-muted small mt-2 text-center">
                    * แกน X = สินค้า / แต่ละสี = ปี (เพื่อเปรียบเทียบกัน)
                </div>
            </div>
        </div>
    </div>

    <!-- Modal กราฟเต็มจอ -->
    <div class="modal fade" id="chartModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-fullscreen-sm-down">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <div class="modal-header bg-light border-0 rounded-top-4 px-4">
                    <h5 class="modal-title fw-bold fs-4">
                        <i class="fas fa-chart-bar me-2 text-primary"></i> กราฟแบบขยาย
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button>
                </div>
                <div class="modal-body p-3 bg-white">
                    <div class="w-100 rounded-3" style="height: 80vh; min-height: 300px;">
                        <canvas id="fullScreenChart" style="width: 100%; height: 100%;"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        let fullScreenChartInstance;

        function showFullScreenChart(originalChartId) {
            const originalChart = Chart.getChart(originalChartId);
            if (!originalChart) return;

            if (fullScreenChartInstance) fullScreenChartInstance.destroy();

            const ctx = document.getElementById('fullScreenChart').getContext('2d');
            const clonedData = JSON.parse(JSON.stringify(originalChart.data));
            const clonedOptions = JSON.parse(JSON.stringify(originalChart.options || {}));

            clonedOptions.plugins = clonedOptions.plugins || {};
            clonedOptions.plugins.legend = {
                display: true,
                position: 'top',
                labels: {
                    font: {
                        size: 16
                    }
                }
            };
            clonedOptions.maintainAspectRatio = false;
            clonedOptions.responsive = true;

            fullScreenChartInstance = new Chart(ctx, {
                type: originalChart.config.type,
                data: clonedData,
                options: clonedOptions
            });

            const modal = new bootstrap.Modal(document.getElementById('chartModal'));
            modal.show();
        }

        document.getElementById('chartModal').addEventListener('shown.bs.modal', () => {
            setTimeout(() => fullScreenChartInstance?.resize(), 200);
        });

        // ----- Data จาก PHP -----
        const productLabels = <?= json_encode($products, JSON_UNESCAPED_UNICODE) ?>;
        const years = <?= json_encode($years, JSON_UNESCAPED_UNICODE) ?>;
        const dataByYear = <?= json_encode($dataByYear, JSON_UNESCAPED_UNICODE) ?>;

        // ถ้าสินค้าเยอะ ให้ canvas กว้างขึ้นเพื่อเลื่อนแนวนอนได้
        const canvas = document.getElementById('productsCompareAllYearsChart');
        canvas.style.minWidth = Math.max(900, productLabels.length * 60) + 'px';

        // สร้างสีตาม index ปี
        function colorByIndex(i, alpha = 0.55) {
            const h = (i * 60) % 360;
            return `hsla(${h}, 75%, 50%, ${alpha})`;
        }

        const datasets = years.map((y, i) => ({
            label: 'ปี ' + y,
            data: dataByYear[y],
            backgroundColor: colorByIndex(i, 0.50),
            borderColor: colorByIndex(i, 1.0),
            borderWidth: 1
        }));

        new Chart(canvas, {
            type: 'bar',
            data: {
                labels: productLabels,
                datasets: datasets
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true
                    },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => ` ${ctx.dataset.label}: ${ctx.parsed.y.toLocaleString('th-TH')} บาท`
                        }
                    }
                },
                scales: {
                    x: {
                        ticks: {
                            autoSkip: true,
                            maxRotation: 45,
                            minRotation: 0
                        }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: v => v.toLocaleString('th-TH') + ' บาท'
                        }
                    }
                }
            }
        });
    </script>

</body>

</html>