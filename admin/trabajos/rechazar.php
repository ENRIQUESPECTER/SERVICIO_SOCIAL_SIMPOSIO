<?php
session_start();
require_once '../../includes/conexion.php';
require_once '../../includes/auth.php';
require_once '../../includes/notificaciones.php';

if (!es_admin()) {
    header('Location: ../login_admin.php');
    exit;
}
$mensaje = "";
$tipo_mensaje= "";
$id = intval($_GET['id'] ?? 0);
if (!$id) {
    header('Location: pendientes.php');
    exit;
}

// Iniciar transacción
$conexion->begin_transaction();
try {
    // Actualizar estado del artículo
    $stmt = $conexion->prepare("UPDATE articulo SET estado = 'rechazado', aprobado_por = ?, fecha_aprobacion = NOW() WHERE id_articulo = ?");
    $stmt->bind_param("ii", $_SESSION['id_admin'], $id);
    $stmt->execute();

    
    // Obtener ruta del PDF
    $stmt_pdf = $conexion->prepare("SELECT archivo_pdf FROM actividad_evento WHERE id_articulo = ?");
    $stmt_pdf->bind_param("i", $id);
    $stmt_pdf->execute();
    $pdf_row = $stmt_pdf->get_result()->fetch_assoc();
    if ($pdf_row && !empty($pdf_row['archivo_pdf'])) {
        $ruta = '../../' . $pdf_row['archivo_pdf'];
        if (file_exists($ruta)) unlink($ruta);
        $stmt_up = $conexion->prepare("UPDATE actividad_evento SET archivo_pdf = NULL WHERE id_articulo = ?");
        $stmt_up->bind_param("i", $id);
        $stmt_up->execute();
    }

    // Ocultar la actividad asociada
    $stmt2 = $conexion->prepare("UPDATE actividad_evento SET visible = 0 WHERE id_articulo = ?");
    $stmt2->bind_param("i", $id);
    $stmt2->execute();

    // Notificar al autor del trabajo
    $id_autor = obtener_autor_articulo($conexion, $id);
    if ($id_autor) {
        notificar_trabajo_rechazado($conexion, $id, $id_autor);
    }

    $conexion->commit();
    $mensaje = "Artículo rechazado exitosamente.";
    $tipo_mensaje = "success";
    if ($mensaje):
                echo "<div class=alert alert-",$tipo_mensaje,">
                    ",$mensaje,"</div>";
    endif;
    
    header('refresh:2;url=pendientes.php?mensaje=rechazado');
} catch (Exception $e) {
    $conexion->rollback();
}

exit;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.8.1/css/all.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="../../Css/interfaz_usuario.css">
    <title>Mis Proyectos - SIMPOSIO</title>
    <style>
        .alert {
    border-radius: 10px;
    padding: 15px 20px;
    margin-bottom: 20px;
}
    </style>
</head>
<body>
    <?php if ($mensaje): ?>
                <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show">
                    <?php echo $mensaje; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
</body>