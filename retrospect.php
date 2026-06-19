<?php
session_start();
include 'db.php';

// ตรวจสอบการเข้าสู่ระบบ
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$errorMsg = $errorMsg ?? "";

// ปีปัจจุบันและรายการปีที่มีในฐานข้อมูล
$currentYear  = (int)date('Y');

// ดึงปีที่มีในฐานข้อมูล
$yearsAvailable = [];
$sqlYears = "SELECT DISTINCT year FROM sales ORDER BY year DESC";
$resultYears = $conn->query($sqlYears);
if ($resultYears) {
    while ($row = $resultYears->fetch_assoc()) {
        $yearsAvailable[] = (int)$row['year'];
    }
}
if (empty($yearsAvailable)) {
    // กันกรณีฐานข้อมูลยังไม่มีข้อมูลปี
    $yearsAvailable = [$currentYear, $currentYear - 1];
}

// รับค่าปีจาก GET
$year1 = isset($_GET['year1']) ? (int)$_GET['year1'] : $currentYear;
$year2 = isset($_GET['year2']) ? (int)$_GET['year2'] : $currentYear - 1;

// ดึงยอดขายรายเดือนของทั้งสองปี (ใช้ทำตาราง)
$monthlySalesYear1 = array_fill(1, 12, 0.0);
$monthlySalesYear2 = array_fill(1, 12, 0.0);

$sqlMonthlyOneYear = "SELECT month, SUM(amount) AS total_amount
                      FROM sales
                      WHERE year = ?
                      GROUP BY month";
$stmtMonthlyOneYear = $conn->prepare($sqlMonthlyOneYear);

// ปีที่ 1
$stmtMonthlyOneYear->bind_param("i", $year1);
$stmtMonthlyOneYear->execute();
$res = $stmtMonthlyOneYear->get_result();
while ($row = $res->fetch_assoc()) {
    $m = (int)$row['month'];
    if ($m >= 1 && $m <= 12) $monthlySalesYear1[$m] = (float)$row['total_amount'];
}

// ปีที่ 2
$stmtMonthlyOneYear->bind_param("i", $year2);
$stmtMonthlyOneYear->execute();
$res = $stmtMonthlyOneYear->get_result();
while ($row = $res->fetch_assoc()) {
    $m = (int)$row['month'];
    if ($m >= 1 && $m <= 12) $monthlySalesYear2[$m] = (float)$row['total_amount'];
}
$stmtMonthlyOneYear->close();

// ชื่อเดือน
$monthNames = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

// ฟังก์ชันย่อรูปแบบจำนวนเงิน
function formatShortNumber($number, $precision = 2)
{
    $number = (float)$number;
    if ($number >= 1000000) {
        return number_format($number / 1000000, $precision) . 'M';
    } elseif ($number >= 1000) {
        return number_format($number / 1000, $precision) . 'K';
    }
    return number_format($number, $precision);
}

// ดึงยอดขายรายเดือนสำหรับกราฟ (รวม 2 ปี ใน query เดียว)
$sqlMonthly = "SELECT year, month, SUM(amount) AS total_amount
               FROM sales
               WHERE year IN (?, ?)
               GROUP BY year, month";
$stmtMonthly = $conn->prepare($sqlMonthly);
$stmtMonthly->bind_param("ii", $year1, $year2);
$stmtMonthly->execute();
$resultMonthly = $stmtMonthly->get_result();

$monthlyData = [
    $year1 => array_fill(1, 12, 0.0),
    $year2 => array_fill(1, 12, 0.0),
];
while ($row = $resultMonthly->fetch_assoc()) {
    $y = (int)$row['year'];
    $m = (int)$row['month'];
    if (isset($monthlyData[$y]) && $m >= 1 && $m <= 12) {
        $monthlyData[$y][$m] = (float)$row['total_amount'];
    }
}
$stmtMonthly->close();

// ===== สินค้าขายดี/ขายได้น้อย (รวม 2 ปีในกราฟเดียว) =====
function getProductCompare($conn, $year1, $year2, $limit = 10, $asc = false)
{
    $order = $asc ? "ASC" : "DESC";

    // 1) เลือกรายชื่อสินค้า TOP/WORST จากยอดรวม 2 ปี เพื่อให้ labels เหมือนกัน
    $sqlList = "SELECT product, SUM(amount) AS total_amount
                FROM sales
                WHERE year IN (?, ?)
                GROUP BY product
                ORDER BY total_amount $order
                LIMIT $limit";
    $stmt1 = $conn->prepare($sqlList);
    $stmt1->bind_param("ii", $year1, $year2);
    $stmt1->execute();
    $res1 = $stmt1->get_result();

    $products = [];
    while ($row = $res1->fetch_assoc()) {
        $products[] = $row['product'];
    }
    $stmt1->close();

    if (empty($products)) {
        return [[], [], []];
    }

    // 2) ดึงยอดแยกตามปี เฉพาะสินค้าที่เลือกมา
    $placeholders = implode(',', array_fill(0, count($products), '?'));
    $sqlTotals = "SELECT year, product, SUM(amount) AS total_amount
                  FROM sales
                  WHERE year IN (?, ?) AND product IN ($placeholders)
                  GROUP BY year, product";
    $stmt2 = $conn->prepare($sqlTotals);

    $types  = "ii" . str_repeat("s", count($products));
    $params = array_merge([$year1, $year2], $products); // reindex 0..n

    // bind_param แบบ dynamic (ต้องส่ง reference)
    $refs = [];
    $refs[] = $types;
    foreach ($params as $i => $v) {
        $refs[] = &$params[$i];
    }
    call_user_func_array([$stmt2, 'bind_param'], $refs);

    $stmt2->execute();
    $res2 = $stmt2->get_result();

    $index  = array_flip($products);
    $y1Data = array_fill(0, count($products), 0.0);
    $y2Data = array_fill(0, count($products), 0.0);

    while ($row = $res2->fetch_assoc()) {
        $y = (int)$row['year'];
        $p = $row['product'];
        if (!isset($index[$p])) continue;

        $i   = $index[$p];
        $val = (float)$row['total_amount'];

        if ($y === (int)$year1) $y1Data[$i] = $val;
        if ($y === (int)$year2) $y2Data[$i] = $val;
    }

    $stmt2->close();
    return [$products, $y1Data, $y2Data];
}

// ขายดี/ขายน้อย (รวม 2 ปีในกราฟเดียว)
list($topLabels, $topYear1Data, $topYear2Data) = getProductCompare($conn, $year1, $year2, 10, false);
list($worstLabels, $worstYear1Data, $worstYear2Data) = getProductCompare($conn, $year1, $year2, 10, true);

// ===== ตารางยอดขายสินค้าแบบเปรียบเทียบ (ปีที่ 1 vs ปีที่ 2) =====
$compare_table_rows = "";
$productCompareLabels = [];
$productCompareYear1  = [];
$productCompareYear2  = [];

// เลือกจำนวนสินค้าในตาราง (ปรับได้)
$limitProducts = 20;

// ดึงยอดรวมสินค้าแบบแยก 2 ปี + รวมทั้งหมด (เรียงตามยอดรวม 2 ปี)
$sqlCompareTable = "
    SELECT 
        product,
        SUM(CASE WHEN year = ? THEN amount ELSE 0 END) AS total_y1,
        SUM(CASE WHEN year = ? THEN amount ELSE 0 END) AS total_y2,
        SUM(amount) AS total_all
    FROM sales
    WHERE year IN (?, ?)
    GROUP BY product
    ORDER BY total_all DESC
    LIMIT ?
";
$stmtCompare = $conn->prepare($sqlCompareTable);
$stmtCompare->bind_param("iiiii", $year1, $year2, $year1, $year2, $limitProducts);
$stmtCompare->execute();
$resCompare = $stmtCompare->get_result();

$rank = 1;
while ($row = $resCompare->fetch_assoc()) {
    $product = htmlspecialchars($row['product'] ?? '', ENT_QUOTES, 'UTF-8');
    $y1Total = (float)($row['total_y1'] ?? 0);
    $y2Total = (float)($row['total_y2'] ?? 0);

    $diff = $y1Total - $y2Total;

    // % เปลี่ยนแปลงเทียบปีที่ 2 (ฐาน)
    if ($y2Total == 0 && $y1Total == 0) {
        $pctText = "0.00%";
        $trendClass = "text-muted";
        $trendIcon = "<i class='fas fa-minus'></i>";
    } elseif ($y2Total == 0 && $y1Total > 0) {
        $pctText = "ใหม่";
        $trendClass = "text-success fw-bold";
        $trendIcon = "<i class='fas fa-arrow-up'></i>";
    } else {
        $pct = (($y1Total - $y2Total) / $y2Total) * 100;
        $trendClass = $pct >= 0 ? "text-success fw-bold" : "text-danger fw-bold";
        $trendIcon = $pct >= 0 ? "<i class='fas fa-arrow-up'></i>" : "<i class='fas fa-arrow-down'></i>";
        $pctText = number_format($pct, 2) . "%";
    }

    $productCompareLabels[] = $row['product'];
    $productCompareYear1[]  = (float)($row['total_y1'] ?? 0);
    $productCompareYear2[]  = (float)($row['total_y2'] ?? 0);

    $compare_table_rows .= "<tr>";
    $compare_table_rows .= "<td class='text-center'>{$rank}</td>";
    $compare_table_rows .= "<td>{$product}</td>";
    $compare_table_rows .= "<td class='text-end'>" . number_format($y1Total, 2) . "</td>";
    $compare_table_rows .= "<td class='text-end'>" . number_format($y2Total, 2) . "</td>";
    $compare_table_rows .= "<td class='text-end " . ($diff >= 0 ? "text-success" : "text-danger") . "'>" . number_format($diff, 2) . "</td>";
    $compare_table_rows .= "<td class='text-center {$trendClass}'>{$trendIcon} {$pctText}</td>";
    $compare_table_rows .= "</tr>";

    $rank++;
}
$stmtCompare->close();

if ($compare_table_rows === "") {
    $compare_table_rows = "<tr><td colspan='6' class='text-center text-muted'>ไม่มีข้อมูล</td></tr>";
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>แดชบอร์ดรวมยอดขาย</title>

    <!-- Bootstrap 5.3 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        /* ไฮไลท์ช่องที่มูลค่าสูงสุดของแต่ละเดือน (โทนเขียว) */
        .table td.cell-max,
        .table th.cell-max {
            background-color: #d1e7dd !important;
            /* เขียวอ่อน (bootstrap success-subtle) */
            border: 2px solid #198754 !important;
            /* ขอบเขียว (bootstrap success) */
            color: #0f5132 !important;
            /* ตัวอักษรเขียวเข้ม */
            font-weight: 800 !important;
            box-shadow: inset 0 0 0 9999px rgba(25, 135, 84, .14) !important;
            /* กันโดน stripe กลบ */
            position: relative;
        }
    </style>

</head>

<body>
    <?php include 'topnavbar.php'; ?>

    <div class="container mt-5 mb-5">
        <?php if (!empty($errorMsg)) : ?>
            <div class="alert alert-warning text-center py-2">
                <?= htmlspecialchars($errorMsg) ?>
            </div>
        <?php endif; ?>

        <!-- ฟอร์มเลือกปีเปรียบเทียบ -->
        <form method="GET" class="row g-3 align-items-end justify-content-center mb-4">
            <div class="col-12 col-md-3">
                <label for="year1" class="form-label fw-semibold mb-1">ปีที่ 1</label>
                <select name="year1" id="year1" class="form-select form-select-sm">
                    <?php foreach ($yearsAvailable as $y): ?>
                        <option value="<?= htmlspecialchars($y) ?>" <?= $y == $year1 ? 'selected' : '' ?>>
                            <?= htmlspecialchars($y) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-md-3">
                <label for="year2" class="form-label fw-semibold mb-1">ปีที่ 2</label>
                <select name="year2" id="year2" class="form-select form-select-sm">
                    <?php foreach ($yearsAvailable as $y): ?>
                        <option value="<?= htmlspecialchars($y) ?>" <?= $y == $year2 ? 'selected' : '' ?>>
                            <?= htmlspecialchars($y) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-md-2 d-grid">
                <button type="submit" class="btn btn-primary btn-sm">เปรียบเทียบ</button>
            </div>
        </form>

        <!-- หัวข้อ -->
        <h5 class="fw-bold text-center mb-3">
            เปรียบเทียบยอดขายรายเดือน ( ปี <?= htmlspecialchars($year1) ?> vs <?= htmlspecialchars($year2) ?> )
        </h5>

        <!-- ตารางยอดขาย -->
        <div class="table-responsive">
            <table class="table table-bordered text-center align-middle">
                <thead class="table-light">
                    <tr>
                        <th>เดือน</th>
                        <?php foreach ($monthNames as $month): ?>
                            <th><?= htmlspecialchars($month) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>

                <tbody>
                    <?php
                    // หา "ค่าสูงสุดของแต่ละเดือน" ระหว่าง 2 ปี (ไว้ทำ highlight)
                    $maxByMonth = [];
                    for ($m = 1; $m <= 12; $m++) {
                        $v1 = (float)($monthlySalesYear1[$m] ?? 0);
                        $v2 = (float)($monthlySalesYear2[$m] ?? 0);
                        $maxByMonth[$m] = max($v1, $v2);
                    }
                    ?>

                    <!-- ปีที่ 1 -->
                    <tr>
                        <td class="fw-bold text-primary"><?= htmlspecialchars($year1) ?></td>
                        <?php for ($m = 1; $m <= 12; $m++):
                            $v = (float)($monthlySalesYear1[$m] ?? 0);
                            $isMax = ($v > 0 && $v == $maxByMonth[$m]); // ถ้าอยากให้ 0 ก็ไฮไลท์ เอา $v > 0 ออก
                        ?>
                            <td class="<?= $isMax ? 'cell-max' : '' ?>" title="<?= number_format($v, 2) ?> บาท">
                                <?= formatShortNumber($v) ?>฿
                            </td>
                        <?php endfor; ?>
                    </tr>

                    <!-- ปีที่ 2 -->
                    <tr>
                        <td class="fw-bold text-secondary"><?= htmlspecialchars($year2) ?></td>
                        <?php for ($m = 1; $m <= 12; $m++):
                            $v = (float)($monthlySalesYear2[$m] ?? 0);
                            $isMax = ($v > 0 && $v == $maxByMonth[$m]);
                        ?>
                            <td class="<?= $isMax ? 'cell-max' : '' ?>" title="<?= number_format($v, 2) ?> บาท">
                                <?= formatShortNumber($v) ?>฿
                            </td>
                        <?php endfor; ?>
                    </tr>

                    <!-- การเปลี่ยนแปลง -->
                    <tr>
                        <td class="fw-bold">การเปลี่ยนแปลง</td>
                        <?php for ($m = 1; $m <= 12; $m++):
                            $sale1 = (float)($monthlySalesYear1[$m] ?? 0);
                            $sale2 = (float)($monthlySalesYear2[$m] ?? 0);

                            if ($sale2 == 0 && $sale1 == 0) {
                                $growth = 0;
                                $class = 'text-muted';
                                $icon = '<i class="fas fa-minus"></i>';
                            } elseif ($sale2 == 0 && $sale1 > 0) {
                                $growth = 100;
                                $class = 'text-success fw-bold';
                                $icon = '<i class="fas fa-arrow-up"></i>';
                            } else {
                                $growth = (($sale1 - $sale2) / $sale2) * 100;
                                $class = $growth >= 0 ? 'text-success fw-bold' : 'text-danger fw-bold';
                                $icon = $growth >= 0 ? '<i class="fas fa-arrow-up"></i>' : '<i class="fas fa-arrow-down"></i>';
                            }
                        ?>
                            <td class="<?= $class ?>">
                                <?= $icon ?> <?= number_format($growth, 2) ?>%
                            </td>
                        <?php endfor; ?>
                    </tr>
                </tbody>
            </table>
        </div>


        <div class="row g-4">
            <!-- กราฟเปรียบเทียบยอดขายรายเดือน -->
            <div class="col-12">
                <div class="card shadow-sm border position-relative">
                    <button type="button" class="btn btn-sm btn-outline-primary position-absolute"
                        style="top: 10px; right: 10px; z-index: 10;"
                        onclick="showFullScreenChart('monthlyCompareChart')">
                        <i class="fas fa-expand"></i> ขยาย
                    </button>
                    <div class="card-body">
                        <h5 class="card-title text-center fw-bold mb-3">เปรียบเทียบยอดขายรายเดือน</h5>
                        <canvas id="monthlyCompareChart" height="100"></canvas>
                    </div>
                </div>
            </div>

            <!--  กราฟยอดขาย Products แบบเปรียบเทียบ -->
            <div class="card shadow mb-4 position-relative">
                <button type="button" class="btn btn-sm btn-outline-primary position-absolute"
                    style="top: 10px; right: 10px; z-index: 10;"
                    onclick="showFullScreenChart('salesProductsCompareChart')">
                    <i class="fas fa-expand"></i> ขยาย
                </button>

                <div class="card-body">
                    <h5 class="card-title text-center">
                        กราฟยอดขาย Products (ปี <?= htmlspecialchars($year1) ?> vs <?= htmlspecialchars($year2) ?>)
                    </h5>

                    <div class="chart-container" style="position: relative; height:60vh; width:100%;">
                        <canvas id="salesProductsCompareChart"></canvas>
                    </div>
                </div>
            </div>


            <!--  กราฟสินค้าขายดี (รวม 2 ปีในกราฟเดียว) -->
            <div class="col-md-6">
                <div class="card shadow-sm border position-relative">
                    <button type="button" class="btn btn-sm btn-outline-primary position-absolute"
                        style="top: 10px; right: 10px; z-index: 10;"
                        onclick="showFullScreenChart('topCompare')">
                        <i class="fas fa-expand"></i> ขยาย
                    </button>
                    <div class="card-body">
                        <h6 class="card-title text-center fw-semibold mb-3">
                            สินค้าขายดี (ปี <?= htmlspecialchars($year1) ?> vs <?= htmlspecialchars($year2) ?>)
                        </h6>
                        <canvas id="topCompare" height="110"></canvas>
                    </div>
                </div>
            </div>

            <!--  กราฟสินค้าขายได้น้อย (รวม 2 ปีในกราฟเดียว) -->
            <div class="col-md-6">
                <div class="card shadow-sm border position-relative">
                    <button type="button" class="btn btn-sm btn-outline-primary position-absolute"
                        style="top: 10px; right: 10px; z-index: 10;"
                        onclick="showFullScreenChart('worstCompare')">
                        <i class="fas fa-expand"></i> ขยาย
                    </button>
                    <div class="card-body">
                        <h6 class="card-title text-center fw-semibold mb-3">
                            สินค้าขายได้น้อย (ปี <?= htmlspecialchars($year1) ?> vs <?= htmlspecialchars($year2) ?>)
                        </h6>
                        <canvas id="worstCompare" height="110"></canvas>
                    </div>
                </div>
            </div>

            <div class="card shadow mt-4">
                <div class="card-body">
                    <h5 class="card-title text-center">
                        เปรียบเทียบยอดขายสินค้า (ปี <?= htmlspecialchars($year1) ?> vs <?= htmlspecialchars($year2) ?>)
                    </h5>

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-center" style="width:80px;">ลำดับ</th>
                                    <th>สินค้า</th>
                                    <th class="text-end" style="width:180px;">ปี <?= htmlspecialchars($year1) ?></th>
                                    <th class="text-end" style="width:180px;">ปี <?= htmlspecialchars($year2) ?></th>
                                    <th class="text-end" style="width:180px;">ส่วนต่าง</th>
                                    <th class="text-center" style="width:160px;">เปลี่ยนแปลง</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?= $compare_table_rows ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal สำหรับแสดงกราฟเต็มจอ -->
    <div class="modal fade" id="chartModal" tabindex="-1" aria-labelledby="chartModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-fullscreen-sm-down">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <div class="modal-header bg-light border-0 rounded-top-4 px-4">
                    <h5 class="modal-title fw-bold fs-4" id="chartModalLabel">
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
            clonedOptions.plugins.tooltip = {
                mode: 'index',
                intersect: false,
                bodyFont: {
                    size: 16
                },
                callbacks: originalChart.options.plugins?.tooltip?.callbacks || {}
            };
            clonedOptions.plugins.title = {
                display: true,
                text: originalChart.options.plugins?.title?.text || 'กราฟ',
                font: {
                    size: 20,
                    weight: 'bold'
                },
                padding: {
                    top: 10,
                    bottom: 20
                }
            };

            if (clonedOptions.scales) {
                if (clonedOptions.scales.x?.ticks) clonedOptions.scales.x.ticks.font = {
                    size: 14
                };
                if (clonedOptions.scales.y?.ticks) clonedOptions.scales.y.ticks.font = {
                    size: 14
                };
            }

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
            setTimeout(() => {
                if (fullScreenChartInstance) fullScreenChartInstance.resize();
            }, 200);
        });

        const year1 = <?= (int)$year1 ?>;
        const year2 = <?= (int)$year2 ?>;

        const monthLabels = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

        // ----------- เปรียบเทียบยอดขายรายเดือน -----------
        const monthlyData = <?= json_encode($monthlyData, JSON_UNESCAPED_UNICODE) ?>;

        new Chart(document.getElementById('monthlyCompareChart'), {
            type: 'line',
            data: {
                labels: monthLabels,
                datasets: [{
                        label: 'ปี ' + year1,
                        data: Object.values(monthlyData[year1]),
                        borderColor: '#007bff',
                        backgroundColor: '#007bff22',
                        fill: false,
                        tension: 0.3
                    },
                    {
                        label: 'ปี ' + year2,
                        data: Object.values(monthlyData[year2]),
                        borderColor: '#ff5722',
                        backgroundColor: '#ff572222',
                        fill: false,
                        tension: 0.3
                    }
                ]
            },
            options: {
                responsive: true,
                plugins: {
                    title: {
                        display: true,
                        text: 'เปรียบเทียบยอดขายรายเดือน'
                    },
                    tooltip: {
                        callbacks: {
                            label: ctx => ctx.dataset.label + ': ' + ctx.parsed.y.toLocaleString('th-TH') + ' บาท'
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: v => v.toLocaleString('th-TH') + ' บาท'
                        }
                    }
                }
            }
        });

        // ----------- ✅ กราฟยอดขาย Products แบบเปรียบเทียบ (ใช้ชุดเดียวกับตาราง) -----------
        const productCompareLabels = <?= json_encode($productCompareLabels, JSON_UNESCAPED_UNICODE) ?>;
        const productCompareYear1 = <?= json_encode($productCompareYear1, JSON_UNESCAPED_UNICODE) ?>;
        const productCompareYear2 = <?= json_encode($productCompareYear2, JSON_UNESCAPED_UNICODE) ?>;

        new Chart(document.getElementById('salesProductsCompareChart'), {
            type: 'bar',
            data: {
                labels: productCompareLabels,
                datasets: [{
                        label: 'ปี ' + year1,
                        data: productCompareYear1,
                        backgroundColor: '#007bff55',
                        borderColor: '#007bff',
                        borderWidth: 1
                    },
                    {
                        label: 'ปี ' + year2,
                        data: productCompareYear2,
                        backgroundColor: '#ff572255',
                        borderColor: '#ff5722',
                        borderWidth: 1
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    title: {
                        display: true,
                        text: 'กราฟยอดขาย Products (ปี ' + year1 + ' vs ' + year2 + ')'
                    },
                    tooltip: {
                        callbacks: {
                            label: ctx => ctx.dataset.label + ': ' + ctx.parsed.y.toLocaleString('th-TH') + ' บาท'
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: v => v.toLocaleString('th-TH') + ' บาท'
                        }
                    }
                }
            }
        });

        // -----------  กราฟสินค้า (รวม 2 ปีในกราฟเดียว เหลือ 2 กราฟ) -----------
        const topLabels = <?= json_encode($topLabels, JSON_UNESCAPED_UNICODE) ?>;
        const topYear1Data = <?= json_encode($topYear1Data, JSON_UNESCAPED_UNICODE) ?>;
        const topYear2Data = <?= json_encode($topYear2Data, JSON_UNESCAPED_UNICODE) ?>;

        const worstLabels = <?= json_encode($worstLabels, JSON_UNESCAPED_UNICODE) ?>;
        const worstYear1Data = <?= json_encode($worstYear1Data, JSON_UNESCAPED_UNICODE) ?>;
        const worstYear2Data = <?= json_encode($worstYear2Data, JSON_UNESCAPED_UNICODE) ?>;

        function createCompareBarChart(canvasId, title, labels, dataY1, dataY2) {
            new Chart(document.getElementById(canvasId), {
                type: 'bar',
                data: {
                    labels,
                    datasets: [{
                            label: 'ปี ' + year1,
                            data: dataY1,
                            backgroundColor: '#007bff55',
                            borderColor: '#007bff',
                            borderWidth: 1
                        },
                        {
                            label: 'ปี ' + year2,
                            data: dataY2,
                            backgroundColor: '#ff572255',
                            borderColor: '#ff5722',
                            borderWidth: 1
                        }
                    ]
                },
                options: {
                    responsive: true,
                    plugins: {
                        title: {
                            display: true,
                            text: title
                        },
                        tooltip: {
                            callbacks: {
                                label: ctx => ctx.dataset.label + ': ' + ctx.parsed.y.toLocaleString('th-TH') + ' บาท'
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: v => v.toLocaleString('th-TH') + ' บาท'
                            }
                        }
                    }
                }
            });
        }

        createCompareBarChart('topCompare', 'สินค้าขายดี (ปี ' + year1 + ' vs ' + year2 + ')', topLabels, topYear1Data, topYear2Data);
        createCompareBarChart('worstCompare', 'สินค้าขายได้น้อย (ปี ' + year1 + ' vs ' + year2 + ')', worstLabels, worstYear1Data, worstYear2Data);
    </script>

</body>

</html>