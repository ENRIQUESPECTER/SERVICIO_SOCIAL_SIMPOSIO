<?php
session_start();
require_once '../../includes/conexion.php';
require_once '../../includes/auth.php';
require_once '../../includes/notificaciones.php';

if (!es_admin()) {
    header('Location: ../login_admin.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: lista_patrocinios.php');
    exit;
}

$id_patrocinio = intval($_POST['id_patrocinio'] ?? 0);
$accion = $_POST['accion'] ?? '';
$comentarios = trim($_POST['comentarios_admin'] ?? '');

if (!$id_patrocinio || !in_array($accion, ['aceptar', 'rechazar', 'eliminar'])) {
    $_SESSION['mensaje_patrocinio'] = "Datos de solicitud inválidos.";
    $_SESSION['tipo_mensaje_patrocinio'] = "danger";
    header('Location: lista_patrocinios.php');
    exit;
}

// Acción: Eliminar / Liberar registro de patrocinio
if ($accion === 'eliminar') {
    $conexion->begin_transaction();
    try {
        $stmt = $conexion->prepare("DELETE FROM patrocinios WHERE id_patrocinio = ?");
        $stmt->bind_param("i", $id_patrocinio);
        $stmt->execute();
        $conexion->commit();

        $_SESSION['mensaje_patrocinio'] = "El registro del patrocinio (#$id_patrocinio) ha sido liberado/eliminado correctamente del sistema.";
        $_SESSION['tipo_mensaje_patrocinio'] = "success";
    } catch (Exception $e) {
        $conexion->rollback();
        $_SESSION['mensaje_patrocinio'] = "Error al eliminar el patrocinio: " . $e->getMessage();
        $_SESSION['tipo_mensaje_patrocinio'] = "danger";
    }
    header('Location: lista_patrocinios.php');
    exit;
}

$nuevo_estado = ($accion === 'aceptar') ? 'aceptado' : 'rechazado';

$conexion->begin_transaction();
try {
    // 1. Actualizar el estado del patrocinio
    $stmt = $conexion->prepare("
        UPDATE patrocinios 
        SET estado = ?, 
            comentarios_autor = ?, 
            fecha_respuesta = NOW() 
        WHERE id_patrocinio = ?
    ");
    $stmt->bind_param("ssi", $nuevo_estado, $comentarios, $id_patrocinio);
    $stmt->execute();

    if ($stmt->affected_rows === 0 && $stmt->errno !== 0) {
        throw new Exception("No se pudo actualizar el patrocinio.");
    }

    // 2. Disparar notificaciones a la empresa y al autor del proyecto
    notificar_patrocinio_admin_decision($conexion, $id_patrocinio, $nuevo_estado, $comentarios);

    $conexion->commit();

    $_SESSION['mensaje_patrocinio'] = "La solicitud de patrocinio ha sido " . ($nuevo_estado === 'aceptado' ? 'APROBADA' : 'RECHAZADA') . " correctamente y se enviaron las notificaciones correspondientes.";
    $_SESSION['tipo_mensaje_patrocinio'] = "success";
} catch (Exception $e) {
    $conexion->rollback();
    $_SESSION['mensaje_patrocinio'] = "Error al procesar la solicitud: " . $e->getMessage();
    $_SESSION['tipo_mensaje_patrocinio'] = "danger";
}

header('Location: lista_patrocinios.php');
exit;
