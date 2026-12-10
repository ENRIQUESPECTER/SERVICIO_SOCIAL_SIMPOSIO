<?php
session_start();
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

include 'config/database.php';
require_once '../includes/conexion.php';
require_once '../includes/auth.php';
require_once '../includes/funciones.php';
require_once '../includes/notificaciones.php';

if (!esta_logeado()) {
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión para solicitar una constancia.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Método no permitido.']);
    exit;
}

$id_evento = intval($_POST['id_evento'] ?? 0);
if (!$id_evento) {
    echo json_encode(['success' => false, 'message' => 'ID de evento inválido o no especificado.']);
    exit;
}

$id_usuario = $_SESSION['id_usuario'];

// 1. Obtener información del usuario
$stmt = $conexion->prepare("SELECT id_usuario, nombre, apellidos, correo, tipo_usuario FROM usuario WHERE id_usuario = ?");
$stmt->bind_param("i", $id_usuario);
$stmt->execute();
$usuario = $stmt->get_result()->fetch_assoc();

if (!$usuario) {
    echo json_encode(['success' => false, 'message' => 'Usuario no encontrado.']);
    exit;
}

$nombre_completo = trim($usuario['nombre'] . ' ' . ($usuario['apellidos'] ?? ''));
$email = $usuario['correo'];
$rol = ($usuario['tipo_usuario'] == 'docente') ? 'ponente' : 'ponente'; // ponente como rol académico

// 2. Obtener y validar el evento
$stmt = $conexion->prepare("SELECT id_evento, titulo, fecha, hora_inicio, hora_fin FROM evento WHERE id_evento = ?");
$stmt->bind_param("i", $id_evento);
$stmt->execute();
$evento = $stmt->get_result()->fetch_assoc();

if (!$evento) {
    echo json_encode(['success' => false, 'message' => 'El evento especificado no existe.']);
    exit;
}

// 3. Validar que el evento ya haya concluido
$fecha_evento = $evento['fecha'];
$hora_fin_evento = $evento['hora_fin'] ?? '23:59:59';
$fecha_hora_evento = strtotime("$fecha_evento $hora_fin_evento");
$ahora = time();

if ($fecha_hora_evento > $ahora) {
    echo json_encode([
        'success' => false, 
        'message' => 'El evento "' . htmlspecialchars($evento['titulo']) . '" aún no ha finalizado. Podrás solicitar tu constancia a partir del ' . date('d/m/Y', strtotime($fecha_evento)) . '.'
    ]);
    exit;
}

// 4. Validar que el usuario haya registrado o participado en al menos un trabajo en este evento
$stmt_participacion = $conexion->prepare("
    SELECT COUNT(*) as total_trabajos
    FROM articulo a
    WHERE a.id_evento = ? AND (
        a.id_usuario = ? 
        OR a.id_articulo IN (
            SELECT aa.id_articulo 
            FROM articulo_alumno aa 
            JOIN alumno al ON aa.id_alumno = al.id_alumno 
            WHERE al.id_usuario = ?
        )
        OR a.id_articulo IN (
            SELECT ad.id_articulo 
            FROM articulo_docente ad 
            JOIN docente d ON ad.id_docente = d.id_docente 
            WHERE d.id_usuario = ?
        )
    )
");
$stmt_participacion->bind_param("iiii", $id_evento, $id_usuario, $id_usuario, $id_usuario);
$stmt_participacion->execute();
$participacion = $stmt_participacion->get_result()->fetch_assoc();

if (!$participacion || $participacion['total_trabajos'] == 0) {
    echo json_encode([
        'success' => false, 
        'message' => 'No tienes trabajos registrados en el evento "' . htmlspecialchars($evento['titulo']) . '". Solo los participantes con trabajos registrados pueden solicitar constancia.'
    ]);
    exit;
}

// 5. Conectar a la base de datos de constancias y verificar solicitudes existentes
$database = new Database();
$db = $database->getConnection();

if (!$db) {
    echo json_encode(['success' => false, 'message' => 'Error al conectar con el módulo de constancias.']);
    exit;
}

$query_check = "SELECT id, estado FROM solicitudes_constancias WHERE email = :email AND nombre_conferencia = :evento ORDER BY fecha_solicitud DESC LIMIT 1";
$stmt_check = $db->prepare($query_check);
$stmt_check->execute([
    ':email' => $email,
    ':evento' => $evento['titulo']
]);
$solicitud_existente = $stmt_check->fetch(PDO::FETCH_ASSOC);

if ($solicitud_existente) {
    if ($solicitud_existente['estado'] === 'pendiente') {
        echo json_encode([
            'success' => false, 
            'message' => 'Ya tienes una solicitud pendiente para este evento. La administración la revisará a la brevedad.'
        ]);
        exit;
    } elseif ($solicitud_existente['estado'] === 'aprobada') {
        echo json_encode([
            'success' => false, 
            'message' => 'Tu constancia para este evento ya ha sido aprobada previamente.'
        ]);
        exit;
    }
}

// 6. Insertar la nueva solicitud automática
$query_insert = "
    INSERT INTO solicitudes_constancias 
    (nombre_completo, email, rol, nombre_conferencia, fecha_participacion, estado) 
    VALUES (:nombre, :email, :rol, :conferencia, :fecha, 'pendiente')
";
$stmt_insert = $db->prepare($query_insert);
$result = $stmt_insert->execute([
    ':nombre' => $nombre_completo,
    ':email' => $email,
    ':rol' => $rol,
    ':conferencia' => $evento['titulo'],
    ':fecha' => $fecha_evento
]);

if ($result) {
    echo json_encode([
        'success' => true, 
        'message' => '¡Solicitud enviada correctamente! Se ha procesado tu solicitud para el evento "' . htmlspecialchars($evento['titulo']) . '". Recibirás tu constancia una vez aprobada por la administración.'
    ]);
} else {
    echo json_encode([
        'success' => false, 
        'message' => 'Ocurrió un error al registrar la solicitud de constancia.'
    ]);
}
exit;