<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
include 'config/database.php';

$db = (new Database())->getConnection();
$action = $_GET['action'] ?? 'read_todas';

if ($action === 'read_pendientes') {
    $query = "SELECT * FROM solicitudes_constancias WHERE estado = 'pendiente' ORDER BY fecha_solicitud DESC";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $solicitudes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['success' => true, 'solicitudes' => $solicitudes]);
} elseif ($action === 'read_todas') {
    $query = "SELECT * FROM solicitudes_constancias ORDER BY CASE WHEN estado = 'pendiente' THEN 0 ELSE 1 END, fecha_solicitud DESC";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $solicitudes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['success' => true, 'solicitudes' => $solicitudes]);
} else {
    echo json_encode(['success' => false, 'message' => 'Acción no válida']);
}
?>