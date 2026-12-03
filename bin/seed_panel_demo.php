<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config.php';
if (!in_array(DB_HOST, ['localhost', '127.0.0.1', '::1'], true)) {
    throw new RuntimeException('This presentation seed targets local installations.');
}
$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
$names = ['Mara','Paolo','Inez','Luis','Celia','Tomas','Pia','Nico'];
$families = ['Ramos','Flores','Cruz','Reyes','Santos','Rivera'];
$find = $pdo->prepare('SELECT id FROM residents WHERE address = ? AND user_id IS NULL');
$resident = $pdo->prepare('INSERT INTO residents (first_name,last_name,address,purok,birth_date,gender,is_senior,is_verified,occupation) VALUES (?,?,?,?,?,?,?,?,?)');
$appointment = $pdo->prepare('INSERT INTO appointments (resident_id,appointment_type,purpose,appointment_date,time_slot,status,created_at) VALUES (?,?,?,?,?,?,?)');
$request = $pdo->prepare('INSERT INTO document_requests (reference_no,resident_id,document_type_id,purpose,amount_due,payment_status,status,requested_at) VALUES (?,?,?,?,?,?,?,?)');
$types = $pdo->query('SELECT id,fee FROM document_types WHERE is_active=1 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
if (!$types) { throw new RuntimeException('An active document type is required.'); }
if (!$pdo->query("SELECT GET_LOCK('onelara_panel_seed',10)")->fetchColumn()) {
    throw new RuntimeException('Another seed is running.');
}
$pdo->beginTransaction();
try {
    $added = 0;
    for ($i = 0; $i < 48; $i++) {
        $address = sprintf('[Panel Demo] %02d Sampaguita Street', $i + 1);
        $find->execute([$address]);
        if ($find->fetchColumn()) { continue; }
        $age = 19 + ($i * 7) % 62;
        $resident->execute([$names[$i % 8], $families[intdiv($i,8)], $address, 'Purok '.(1 + $i % 6),
            $today->modify("-$age years")->modify("-$i days")->format('Y-m-d'), $i % 2 ? 'Male' : 'Female',
            (int) ($age >= 60), 1, ['Shopkeeper','Teacher','Carpenter','Vendor','Clerk'][$i % 5]]);
        $id = $pdo->lastInsertId();
        $days = 2 + $i;
        $created = $today->modify("-$days days")->format('Y-m-d 08:00:00');
        $status = ['pending','confirmed','completed','cancelled'][$i % 4];
        $offset = $i % 4 < 2 ? $i + 1 : 1 - $days;
        $appointment->execute([$id, $i % 3 ? 'barangay_service' : 'health_center',
            $i % 3 ? '[Demo] Document assistance' : '[Demo] Routine checkup',
            $today->modify("$offset days")->format('Y-m-d'), '09:00', $status, $created]);
        $type = $types[$i % count($types)];
        $request->execute([sprintf('PANEL-DEMO-%03d',$i + 1), $id, $type['id'],
            ['School enrollment','Employment application','Scholarship application'][$i % 3], $type['fee'],
            $type['fee'] > 0 ? 'unpaid' : 'not_required', 'pending', $created]);
        $added++;
    }
    $pdo->commit();
    echo "Added $added residents, $added appointments and $added document requests.\n";
    echo 'Verified linked demo records: '.$pdo->query("SELECT COUNT(DISTINCT r.id) FROM residents r JOIN appointments a ON a.resident_id=r.id JOIN document_requests d ON d.resident_id=r.id WHERE r.address LIKE '[Panel Demo] %' AND d.reference_no LIKE 'PANEL-DEMO-%'")->fetchColumn()." residents.\n";
} catch (Throwable $error) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    throw $error;
}
