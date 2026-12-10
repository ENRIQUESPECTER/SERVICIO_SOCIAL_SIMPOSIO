<?php
session_start();
require_once 'includes/conexion.php';
require_once 'includes/auth.php';
require_once 'includes/funciones.php';
require_once 'includes/notificaciones.php';

// Verificar si el usuario está logueado
if (!esta_logeado()) {
    header('Location: login.php');
    exit;
}

$mensaje = '';
$tipo_mensaje = '';

// Obtener información del usuario
$stmt = $conexion->prepare("SELECT u.*, 
    a.id_alumno, a.matricula, a.carrera, a.semestre,
    d.id_docente, d.especialidad, d.grado_academico,
    e.id_empresa, e.nombre_empresa, e.sector
    FROM usuario u
    LEFT JOIN alumno a ON u.id_usuario = a.id_usuario
    LEFT JOIN docente d ON u.id_usuario = d.id_usuario
    LEFT JOIN empresa e ON u.id_usuario = e.id_usuario
    WHERE u.id_usuario = ?");
$stmt->bind_param("i", $_SESSION['id_usuario']);
$stmt->execute();
$usuario = $stmt->get_result()->fetch_assoc();

if (!$usuario) {
    die("Usuario no encontrado");
}

$tipo_usuario = $usuario['tipo_usuario'];
$id_especifico = obtener_id_especifico($usuario);
// Función auxiliar para verificar si un usuario es autor de un proyecto (alumno/docente/usuario)
function es_autor_proyecto($conexion, $id_articulo, $id_usuario) {
    // 1. Verificar si es alumno autor
    $stmt = $conexion->prepare("SELECT 1 FROM articulo_alumno aa JOIN alumno a ON aa.id_alumno = a.id_alumno WHERE aa.id_articulo = ? AND a.id_usuario = ? AND aa.rol = 'autor'");
    $stmt->bind_param("ii", $id_articulo, $id_usuario);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) return true;
    
    // 2. Verificar si es docente autor
    $stmt = $conexion->prepare("SELECT 1 FROM articulo_docente ad JOIN docente d ON ad.id_docente = d.id_docente WHERE ad.id_articulo = ? AND d.id_usuario = ?");
    $stmt->bind_param("ii", $id_articulo, $id_usuario);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) return true;

    // 3. Verificar si es autor directo en articulo
    $stmt = $conexion->prepare("SELECT 1 FROM articulo WHERE id_articulo = ? AND id_usuario = ?");
    $stmt->bind_param("ii", $id_articulo, $id_usuario);
    $stmt->execute();
    return $stmt->get_result()->num_rows > 0;
}

// Procesar eliminación si se solicita
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['accion']) && $_POST['accion'] == 'eliminar') {
    $id_proyecto = intval($_POST['id_proyecto']);
    
    // Verificar que el usuario sea autor (tiene permiso para eliminar)
    $es_autor = false;
    if ($id_especifico) {
        if ($id_especifico['tipo'] == 'alumno') {
            $stmt = $conexion->prepare("SELECT COUNT(*) FROM articulo_alumno WHERE id_articulo = ? AND id_alumno = ? AND rol = 'autor'");
            $stmt->bind_param("ii", $id_proyecto, $id_especifico['id']);
        } elseif ($id_especifico['tipo'] == 'docente') {
            $stmt = $conexion->prepare("SELECT COUNT(*) FROM articulo_docente WHERE id_articulo = ? AND id_docente = ?");
            $stmt->bind_param("ii", $id_proyecto, $id_especifico['id']);
        } elseif ($id_especifico['tipo'] == 'empresa') {
            $stmt = $conexion->prepare("SELECT COUNT(*) FROM articulo WHERE id_articulo = ? AND id_usuario = ?");
            $stmt->bind_param("ii", $id_proyecto, $_SESSION['id_usuario']);
        }
        if (isset($stmt)) {
            $stmt->execute();
            $es_autor = $stmt->get_result()->fetch_row()[0] > 0;
        }
    }
    
    if ($es_autor) {
        // Eliminar imágenes físicas (opcional, podrías implementarlo después)
        // Por ahora solo eliminamos registros
        // ✅ AGREGAR: Obtener el título del proyecto antes de eliminarlo
        $stmt_titulo = $conexion->prepare("SELECT titulo FROM articulo WHERE id_articulo = ?");
        $stmt_titulo->bind_param("i", $id_proyecto);
        $stmt_titulo->execute();
        $titulo_proyecto = $stmt_titulo->get_result()->fetch_assoc()['titulo'];
        $conexion->begin_transaction();
        try {
            // Eliminar actividad asociada (si existe)
            $stmt = $conexion->prepare("DELETE FROM actividad_evento WHERE id_articulo = ?");
            $stmt->bind_param("i", $id_proyecto);
            $stmt->execute();
            
            // Eliminar relaciones
            $stmt = $conexion->prepare("DELETE FROM articulo_alumno WHERE id_articulo = ?");
            $stmt->bind_param("i", $id_proyecto);
            $stmt->execute();
            
            $stmt = $conexion->prepare("DELETE FROM articulo_docente WHERE id_articulo = ?");
            $stmt->bind_param("i", $id_proyecto);
            $stmt->execute();
            
            $stmt = $conexion->prepare("DELETE FROM coautor_externo WHERE id_articulo = ?");
            $stmt->bind_param("i", $id_proyecto);
            $stmt->execute();
            
            $stmt = $conexion->prepare("DELETE FROM proyecto_imagen WHERE id_articulo = ?");
            $stmt->bind_param("i", $id_proyecto);
            $stmt->execute();
            
            // Eliminar artículo
            $stmt = $conexion->prepare("DELETE FROM articulo WHERE id_articulo = ?");
            $stmt->bind_param("i", $id_proyecto);
            $stmt->execute();

            // Notificar a los demás participantes que el proyecto fue eliminado
            notificar_eliminacion_proyecto($conexion, $id_proyecto, $_SESSION['id_usuario'], $titulo_proyecto);
            
            $conexion->commit();
            $mensaje = "Proyecto eliminado exitosamente.";
            $tipo_mensaje = "success";
        } catch (Exception $e) {
            $conexion->rollback();
            $mensaje = "Error al eliminar: " . $e->getMessage();
            $tipo_mensaje = "danger";
        }
    } else {
        $mensaje = "No tienes permiso para eliminar este proyecto.";
        $tipo_mensaje = "warning";
    }
}

// Obtener proyectos del usuario
$proyectos = [];

if ($id_especifico) {
    if ($id_especifico['tipo'] == 'alumno') {
        $sql = "
            SELECT 
                a.id_articulo,
                a.titulo,
                a.tipo_trabajo,
                a.categoria,
                a.estado,
                aa.rol,
                CASE WHEN aa.rol = 'autor' THEN 'Autor' ELSE 'Coautor' END as participacion,
                (SELECT COUNT(*) FROM articulo_alumno aa2 WHERE aa2.id_articulo = a.id_articulo AND aa2.rol = 'coautor') as num_coautores_internos,
                (SELECT COUNT(*) FROM coautor_externo ce WHERE ce.id_articulo = a.id_articulo) as num_coautores_externos,
                (SELECT COUNT(*) FROM actividad_evento ae WHERE ae.id_articulo = a.id_articulo) as tiene_horario,
                (SELECT COUNT(*) FROM patrocinios p WHERE p.id_articulo = a.id_articulo AND p.estado = 'pendiente') as solicitudes_pendientes,
                (SELECT COUNT(*) FROM patrocinios p WHERE p.id_articulo = a.id_articulo AND p.estado = 'aceptado') as patrocinadores_aceptados
            FROM articulo a
            INNER JOIN articulo_alumno aa ON a.id_articulo = aa.id_articulo
            WHERE aa.id_alumno = ?
            ORDER BY a.id_articulo DESC
        ";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("i", $id_especifico['id']);
    } elseif ($id_especifico['tipo'] == 'docente') {
        $sql = "
            SELECT 
                a.id_articulo,
                a.titulo,
                a.tipo_trabajo,
                a.categoria,
                a.estado,
                'autor' as rol,
                'Autor' as participacion,
                0 as num_coautores_internos,
                (SELECT COUNT(*) FROM coautor_externo ce WHERE ce.id_articulo = a.id_articulo) as num_coautores_externos,
                (SELECT COUNT(*) FROM actividad_evento ae WHERE ae.id_articulo = a.id_articulo) as tiene_horario,
                (SELECT COUNT(*) FROM patrocinios p WHERE p.id_articulo = a.id_articulo AND p.estado = 'pendiente') as solicitudes_pendientes,
                (SELECT COUNT(*) FROM patrocinios p WHERE p.id_articulo = a.id_articulo AND p.estado = 'aceptado') as patrocinadores_aceptados
            FROM articulo a
            INNER JOIN articulo_docente ad ON a.id_articulo = ad.id_articulo
            WHERE ad.id_docente = ?
            ORDER BY a.id_articulo DESC
        ";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("i", $id_especifico['id']);
    } elseif ($id_especifico['tipo'] == 'empresa') {
        $sql = "
            SELECT 
                a.id_articulo,
                a.titulo,
                a.tipo_trabajo,
                a.categoria,
                a.estado,
                'autor' as rol,
                'Autor' as participacion,
                0 as num_coautores_internos,
                (SELECT COUNT(*) FROM coautor_externo ce WHERE ce.id_articulo = a.id_articulo) as num_coautores_externos,
                (SELECT COUNT(*) FROM actividad_evento ae WHERE ae.id_articulo = a.id_articulo) as tiene_horario
            FROM articulo a
            WHERE a.id_usuario = ?
            ORDER BY a.id_articulo DESC
        ";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("i", $_SESSION['id_usuario']);
    }
    
    if (isset($stmt)) {
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $proyectos[] = $row;
        }
    }
}

// Estadísticas
$total_proyectos = count($proyectos);
$autor_count = 0;
$coautor_count = 0;
foreach ($proyectos as $p) {
    if ($p['participacion'] == 'Autor') $autor_count++;
    else $coautor_count++;
}

// Colores para tipos de trabajo
$colores_tipo = [
    'cartel'    => ['bg' => '#ffc107', 'icon' => 'fa-image', 'text' => 'Cartel'],
    'ponencia'  => ['bg' => '#17a2b8', 'icon' => 'fa-chalkboard-teacher', 'text' => 'Ponencia'],
    'taller'    => ['bg' => '#28a745', 'icon' => 'fa-tools', 'text' => 'Taller'],
    'prototipo' => ['bg' => '#6f42c1', 'icon' => 'fa-cube', 'text' => 'Prototipo']
];

$revisiones_pendientes = 0;
if (es_docente()) {
    $stmt = $conexion->prepare("SELECT id_docente FROM docente WHERE id_usuario = ?");
    $stmt->bind_param("i", $_SESSION['id_usuario']);
    $stmt->execute();
    $docente = $stmt->get_result()->fetch_assoc();
    if ($docente) {
        $revisiones_pendientes = contar_revisiones_docente($conexion, $docente['id_docente']);
    }
}
// Obtener notificaciones para el navbar
$total_notificaciones = 0;
$notificaciones_no_leidas = [];
$ultimas_notificaciones = [];
if (esta_logeado()) {
    $total_notificaciones = contar_notificaciones_no_leidas($conexion, $_SESSION['id_usuario']);
    $notificaciones_no_leidas = obtener_notificaciones_no_leidas($conexion, $_SESSION['id_usuario'], 5);
    $ultimas_notificaciones = obtener_notificaciones($conexion, $_SESSION['id_usuario'], 0, 10);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.8.1/css/all.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="Css/interfaz_usuario.css">
    <title>Mis Proyectos - SIMPOSIO</title>
    <style>
        /* Estilos adicionales (puedes copiar los que ya tenías) */
        .proyectos-container { max-width: 1400px; margin: 100px auto; padding: 0 20px; }
        .proyectos-card { background: white; border-radius: 20px; box-shadow: 0 10px 40px rgba(0,0,0,0.1); overflow: hidden; }
        .proyectos-header { background: linear-gradient(135deg, #293e6b, #1a2b4a); color: white; padding: 30px; text-align: center; }
        .proyectos-body { padding: 40px; }
        .stats-row { display: grid; grid-template-columns: repeat(4,1fr); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: #f8f9fa; border-radius: 15px; padding: 20px; text-align: center; border: 1px solid #dee2e6; }
        .stat-icon { font-size: 2.5rem; color: #293e6b; }
        .stat-number { font-size: 2rem; font-weight: bold; color: #293e6b; }
        .btn-agregar { background: #28a745; color: white; padding: 12px 30px; border-radius: 10px; text-decoration: none; display: inline-flex; align-items: center; gap: 10px; }
        .btn-agregar:hover { background: #218838; transform: translateY(-2px); }
        .table-container { background: white; border-radius: 15px; padding: 20px; border: 1px solid #e9ecef; overflow-x: auto; }
        .table thead th { background: #293e6b; color: white; border: none; padding: 15px; vertical-align: middle; }
        .badge-tipo { padding: 5px 10px; border-radius: 20px; color: white; display: inline-block; }
        .badge-autor { background: #293e6b; color: white; }
        .badge-coautor { background: #6c757d; color: white; }
        .acciones-contenedor {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            align-items: center;
        }
        .btn-accion-tabla {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            padding: 6px 12px;
            font-size: 0.85rem;
            font-weight: 500;
            border-radius: 8px;
            border: none;
            text-decoration: none !important;
            transition: all 0.2s ease;
            white-space: nowrap;
            cursor: pointer;
            line-height: 1.5;
        }
        .btn-accion-tabla:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(0,0,0,0.15);
        }
        .btn-accion-ver { background-color: #0dcaf0; color: #000; }
        .btn-accion-ver:hover { background-color: #31d2f2; color: #000; }
        .btn-accion-editar { background-color: #ffc107; color: #000; }
        .btn-accion-editar:hover { background-color: #ffca2c; color: #000; }
        .btn-accion-eliminar { background-color: #dc3545; color: #fff; }
        .btn-accion-eliminar:hover { background-color: #bb2d3b; color: #fff; }
        .btn-accion-reenviar { background-color: #fd7e14; color: #fff; }
        .btn-accion-reenviar:hover { background-color: #e36a00; color: #fff; }
        .empty-state { text-align: center; padding: 50px; }
        .empty-state i { font-size: 5rem; color: #dee2e6; }
        .modal-content {
            border-radius: 30px !important;
            overflow: hidden !important;
            border: none !important;
            background: linear-gradient(135deg, #293e6b, #1a2b4a) !important;
        }
        .modal-body {
            background: white;
            margin: 0 1px;
        }
        .modal-footer {
            background: white;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark fixed-top" id="mainNav" style="background-color: #293e6b;">
        <div class="container-fluid">
            <a class="navbar-brand" href="simposio.php">
                <i class="fas fa-calculator me-2"></i>SIMPOSIO FESC C4
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item"><a class="nav-link" href="simposio.php"><i class="fas fa-home me-1"></i>Simposio</a></li>
                    <li class="nav-item"><a class="nav-link" href="convocatoria.php"><i class="fas fa-scroll me-1"></i>Convocatoria</a></li>
                    <li class="nav-item"><a class="nav-link" href="ponencias.php"><i class="fas fa-chalkboard me-1"></i>Ponencias</a></li>
                    <li class="nav-item"><a class="nav-link" href="programa/index_programa.php"><i class="fas fa-calendar me-1"></i>Programa</a></li>
                    <?php if (esta_logeado()): ?>
                        <?php if (es_empresa()): ?>
                                <!-- EMPRESA: enlace a Patrocinar -->
                                <li class="nav-item"><a class="nav-link" href="patrocinar_proyectos.php"><i class="fas fa-hand-holding-usd me-2"></i>Patrocinar</a></li>
                        <?php endif; ?>
                        <?php if (es_alumno() || es_docente()): ?>
                        <li class="nav-item"><a class="nav-link" href="mis_proyectos.php"><i class="fas fa-project-diagram me-1"></i>Mis Proyectos</a></li>
                        <li class="nav-item"><a class="nav-link" href="registrar_trabajos.php"><i class="fas fa-upload me-1"></i>Registrar Trabajo</a></li>
                        <?php endif; ?>
                        <!-- ========== DROPDOWN DE NOTIFICACIONES CON BOTÓN ELIMINAR ========== -->
                        <li class="nav-item dropdown">
                            <a class="nav-link" href="#" id="notificacionesDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="fas fa-bell"></i>
                                <?php if ($total_notificaciones > 0): ?>
                                    <span class="badge bg-danger rounded-pill notificacion-badge" style="font-size: 0.7rem; margin-left: -5px; margin-top: -10px;"><?php echo $total_notificaciones; ?></span>
                                <?php endif; ?>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end notificacion-dropdown">
                                <li class="dropdown-header d-flex justify-content-between align-items-center">
                                    <span><i class="fas fa-bell me-2"></i>Notificaciones</span>
                                    <div>
                                        <?php if ($total_notificaciones > 0): ?>
                                            <a href="notificaciones/marcar_todas.php" class="text-decoration-none small me-2">Marcar todas</a>
                                        <?php endif; ?>
                                        <a href="notificaciones/ver_todas.php" class="text-decoration-none small">Ver todas</a>
                                    </div>
                                </li>
                                <li><hr class="dropdown-divider m-0"></li>
                                
                                <?php if ($total_notificaciones == 0 && $ultimas_notificaciones->num_rows == 0): ?>
                                    <li class="no-notificaciones">
                                        <i class="fas fa-inbox"></i>
                                        No hay notificaciones
                                    </li>
                                <?php else: ?>
                                    <?php 
                                    $notif_items = [];
                                    if ($notificaciones_no_leidas) {
                                        while ($notif = $notificaciones_no_leidas->fetch_assoc()) {
                                            $notif_items[] = $notif;
                                        }
                                    }
                                    if ($ultimas_notificaciones) {
                                        $ultimas_notificaciones->data_seek(0);
                                        while ($notif = $ultimas_notificaciones->fetch_assoc()) {
                                            if ($notif['leida'] == 1 && count($notif_items) < 10) {
                                                $notif_items[] = $notif;
                                            }
                                        }
                                    }
                                    
                                    foreach (array_slice($notif_items, 0, 10) as $notif): 
                                    ?>
                                    <li class="dropdown-item notificacion-item" data-id="<?php echo $notif['id_notificacion']; ?>" style="padding: 12px 15px;">
                                        <div class="d-flex align-items-start">
                                            <div class="me-3 flex-shrink-0">
                                                <i class="fas <?php echo $notif['icono'] ?? 'fa-bell'; ?> 
                                                text-<?php echo $notif['tipo'] == 'success' ? 'success' : ($notif['tipo'] == 'danger' ? 'danger' : 'primary'); ?>">
                                                </i>
                                            </div>
                                            <div class="flex-grow-1" style="min-width: 0;">
                                                <div class="fw-bold small"><?php echo htmlspecialchars($notif['titulo']); ?></div>
                                                <div class="small text-muted" style="word-break: break-word; line-height: 1.4;">
                                                    <?php 
                                                    $mensaje_corto = htmlspecialchars($notif['mensaje']);
                                                    if (strlen($mensaje_corto) > 80) {
                                                        $mensaje_corto = substr($mensaje_corto, 0, 80) . '...';
                                                    }
                                                    echo $mensaje_corto;
                                                    ?>
                                                </div>
                                                <div class="small text-muted mt-1">
                                                    <i class="far fa-clock me-1"></i>
                                                    <?php echo time_elapsed_string($notif['fecha_creacion']); ?>
                                                </div>
                                            </div>
                                            <div class="ms-2 flex-shrink-0 d-flex align-items-center gap-1">
                                                <?php if (!$notif['leida']): ?>
                                                    <span class="badge bg-primary rounded-pill" style="font-size: 0.6rem;">Nueva</span>
                                                <?php endif; ?>
                                                <!-- Botón eliminar FUERA del enlace -->
                                                <button type="button" class="btn-eliminar" 
                                                        onclick="eliminarNotificacion(<?php echo $notif['id_notificacion']; ?>, this)"
                                                        title="Eliminar notificación">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </div>
                                        </div>
                                        <!-- Enlace separado que NO cubre el botón -->
                                        <?php if ($notif['enlace']): ?>
                                            <div class="mt-1">
                                                <a href="<?php echo htmlspecialchars($notif['enlace']); ?>" class="small text-decoration-none" 
                                                onclick="marcarNotificacion(<?php echo $notif['id_notificacion']; ?>)">
                                                    <i class="fas fa-eye me-1"></i>Ver detalles
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    </li>
                                    <li><hr class="dropdown-divider m-0"></li>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </ul>
                        </li>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                                <i class="fas fa-user-circle me-1"></i> <?php echo htmlspecialchars($_SESSION['nombre'] ?? 'Usuario'); ?>
                                <?php // Después de contar revisiones de docente, añadir:
                                    if (esta_logeado()) {
                                        $stmt_notif = $conexion->prepare("SELECT COUNT(DISTINCT a.id_articulo) 
                                            FROM articulo a 
                                            JOIN revision_detalles rd ON a.id_articulo = rd.id_articulo 
                                            WHERE a.id_usuario = ? AND a.estado = 'rechazado'");
                                        $stmt_notif->bind_param("i", $_SESSION['id_usuario']);
                                        $stmt_notif->execute();
                                        $notif_count = $stmt_notif->get_result()->fetch_row()[0];
                                        if ($notif_count > 0) {
                                            echo '<span class="badge bg-danger rounded-pill ms-1">' . $notif_count . '</span>';
                                        }
                                    } 
                                ?>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item" href="perfil.php"><i class="fas fa-id-card me-2"></i>Mi Perfil</a></li>
                                <?php if (es_alumno() || es_docente()): ?>
                                <li><a class="dropdown-item active" href="mis_proyectos.php"><i class="fas fa-project-diagram me-2"></i>Mis Proyectos
                                        <?php // Después de contar revisiones de docente, añadir:
                                            if (esta_logeado()) {
                                                $stmt_notif = $conexion->prepare("SELECT COUNT(DISTINCT a.id_articulo) 
                                                    FROM articulo a 
                                                    JOIN revision_detalles rd ON a.id_articulo = rd.id_articulo 
                                                    WHERE a.id_usuario = ? AND a.estado = 'rechazado'");
                                                $stmt_notif->bind_param("i", $_SESSION['id_usuario']);
                                                $stmt_notif->execute();
                                                $notif_count = $stmt_notif->get_result()->fetch_row()[0];
                                                if ($notif_count > 0) {
                                                    echo '<span class="badge bg-danger rounded-pill ms-1">' . $notif_count . '</span>';
                                                }
                                            } 
                                        ?>
                                    </a>
                                </li>
                                <li><a class="dropdown-item" href="constancia_simposio/constancias.php"><i class="fas fa-certificate me-2"></i>Mis Constancias</a></li>
                                <?php endif; ?>
                                <?php if (es_docente()): ?>
                                    <li class="nav-item">
                                        <a class="dropdown-item" href="revisiones.php"><i class="fas fa-tasks me-1"></i>Mis revisiones
                                        <?php if ($revisiones_pendientes > 0): ?>
                                            <span class="badge bg-danger rounded-pill ms-1"><?php echo $revisiones_pendientes; ?></span>
                                        <?php endif; ?>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                <li><a class="dropdown-item" href="notificaciones/preferencias.php"><i class="fas fa-bell me-2"></i>Preferencias</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i>Cerrar sesión</a></li>
                            </ul>
                        </li>
                    <?php else: ?>
                        <li class="nav-item"><a class="nav-link" href="login.php"><i class="fas fa-sign-in-alt me-1"></i>Login</a></li>
                        <li class="nav-item"><a class="nav-link" href="registro.php"><i class="fas fa-user-plus me-1"></i>Registro</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <div class="proyectos-container">
        <div class="proyectos-card">
            <div class="proyectos-header">
                <h2><i class="fas fa-folder-open me-3"></i>Mis Proyectos</h2>
            </div>
            <div class="proyectos-body">
                <?php if ($mensaje): ?>
                <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show">
                    <?php echo $mensaje; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>

                <!-- Stats -->
                <div class="stats-row">
                    <div class="stat-card">
                        <div class="stat-icon"><i class="fas fa-file-alt"></i></div>
                        <div class="stat-number"><?php echo $total_proyectos; ?></div>
                        <div>Total</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon"><i class="fas fa-pen-fancy"></i></div>
                        <div class="stat-number"><?php echo $autor_count; ?></div>
                        <div>Como Autor</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon"><i class="fas fa-users"></i></div>
                        <div class="stat-number"><?php echo $coautor_count; ?></div>
                        <div>Como Coautor</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon"><i class="fas fa-calendar-alt"></i></div>
                        <div class="stat-number"><?php echo max(0, 10 - $total_proyectos); ?></div>
                        <div>Disponibles</div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h4>Lista de Proyectos</h4>
                    <a href="registrar_trabajos.php" class="btn-agregar">
                        <i class="fas fa-plus-circle"></i> Nuevo Proyecto
                    </a>
                </div>

                <?php if (empty($proyectos)): ?>
                <div class="empty-state">
                    <i class="fas fa-folder-open"></i>
                    <h4>No tienes proyectos registrados</h4>
                    <p>Comienza registrando tu primer trabajo.</p>
                    <a href="registrar_trabajos.php" class="btn btn-primary">Registrar Trabajo</a>
                </div>
                <?php else: ?>
                <div class="table-container">
                    <table class="table" id="tabla-proyectos">
                        <thead>
                            <tr>
                                <!--<th>ID</th>-->
                                <th>Título</th>
                                <th>Tipo</th>
                                <th>Participación</th>
                                <th>Coautores</th>
                                <th style="min-width: 170px;"><i class="fas fa-hand-holding-heart me-1"></i>Patrocinadores</th>
                                <!--<th>Horario</th>-->
                                <th style="min-width: 220px;"><i class="fas fa-cogs me-1"></i>Acciones</th>
                                <th><i class="fas fa-info-circle me-1"></i>Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($proyectos as $p): 
                                $tipo = strtolower($p['tipo_trabajo'] ?? 'ponencia');
                                $color = $colores_tipo[$tipo] ?? $colores_tipo['ponencia'];
                                $total_coautores = $p['num_coautores_internos'] + $p['num_coautores_externos'];
                            ?>
                            <tr>
                                <!--<td>#<?php echo $p['id_articulo']; ?></td>-->
                                <td>
                                    <strong><?php echo htmlspecialchars($p['titulo']); ?></strong>
                                    <?php if (!empty($p['categoria'])): ?>
                                    <br><small><?php echo htmlspecialchars($p['categoria']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge-tipo" style="background: <?php echo $color['bg']; ?>">
                                        <i class="fas <?php echo $color['icon']; ?> me-1"></i>
                                        <?php echo $color['text']; ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?php echo ($p['participacion'] == 'Autor') ? 'badge-autor' : 'badge-coautor'; ?>">
                                        <i class="fas <?php echo ($p['participacion'] == 'Autor') ? 'fa-crown' : 'fa-user-friends'; ?> me-1"></i>
                                        <?php echo $p['participacion']; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($total_coautores > 0): ?>
                                        <?php if ($p['num_coautores_internos'] > 0): ?>
                                        <span class="badge bg-info">Internos: <?php echo $p['num_coautores_internos']; ?></span>
                                        <?php endif; ?>
                                        <?php if ($p['num_coautores_externos'] > 0): ?>
                                        <span class="badge bg-secondary">Externos: <?php echo $p['num_coautores_externos']; ?></span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">Sin coautores</span>
                                    <?php endif; ?>
                                </td>
                                <!-- Celda de Patrocinadores -->
                                <td data-label="Patrocinadores">
                                    <?php if ($p['participacion'] == 'Autor'): ?>
                                        <?php
                                        // Obtener conteo de solicitudes pendientes
                                        $stmt_sol = $conexion->prepare("
                                            SELECT COUNT(*) as pendientes
                                            FROM patrocinios p
                                            WHERE p.id_articulo = ? AND p.estado = 'pendiente'
                                        ");
                                        $stmt_sol->bind_param("i", $p['id_articulo']);
                                        $stmt_sol->execute();
                                        $sol_pendientes = $stmt_sol->get_result()->fetch_assoc()['pendientes'] ?? 0;
                                        ?>
                                        
                                        <?php if ($sol_pendientes > 0): ?>
                                            <div class="mb-1">
                                                <span class="badge bg-warning text-dark" title="Solicitud en proceso de autorización por el administrador">
                                                    <i class="fas fa-clock me-1"></i><?php echo $sol_pendientes; ?> en revisión admin
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if ($p['patrocinadores_aceptados'] > 0): ?>
                                            <div class="mt-1">
                                                <button type="button" class="btn btn-sm btn-success" 
                                                        style="padding: 4px 10px; font-size: 0.8rem; border-radius: 12px;"
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#modalVerPatrocinadoresDetalle"
                                                        data-id="<?php echo $p['id_articulo']; ?>"
                                                        data-titulo="<?php echo htmlspecialchars($p['titulo']); ?>"
                                                        onclick="cargarPatrocinadoresDetalle(this)">
                                                    <i class="fas fa-check-circle me-1"></i>
                                                    <?php echo $p['patrocinadores_aceptados']; ?> Patrocinador(es)
                                                    <i class="fas fa-eye ms-1" style="font-size: 0.7rem;"></i>
                                                </button>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if ($sol_pendientes == 0 && $p['patrocinadores_aceptados'] == 0): ?>
                                            <span class="text-muted small">
                                                <i class="fas fa-gem me-1"></i>Sin patrocinadores
                                            </span>
                                        <?php endif; ?>
                                        
                                    <?php else: ?>
                                        <span class="text-muted small">
                                            <i class="fas fa-lock me-1"></i>Solo el autor
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <!--<td>
                                    <?php if ($p['tiene_horario'] > 0): ?>
                                    <span class="badge bg-success">Asignado</span>
                                    <?php else: ?>
                                    <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>-->
                                <td data-label="Acciones">
                                    <div class="acciones-contenedor">
                                        <button type="button" class="btn-accion-tabla btn-accion-ver" onclick="verProyecto(<?php echo $p['id_articulo']; ?>)" title="Ver proyecto">
                                            <i class="fas fa-eye"></i> Ver
                                        </button>
                                        <?php if ($p['participacion'] == 'Autor'): ?>
                                            <button type="button" class="btn-accion-tabla btn-accion-editar" onclick="editarProyecto(<?php echo $p['id_articulo']; ?>)" title="Editar proyecto">
                                                <i class="fas fa-edit"></i> Editar
                                            </button>
                                            <form method="POST" style="margin: 0; display: inline;" onsubmit="return confirm('¿Estás seguro de eliminar este proyecto?')">
                                                <input type="hidden" name="accion" value="eliminar">
                                                <input type="hidden" name="id_proyecto" value="<?php echo $p['id_articulo']; ?>">
                                                <button type="submit" class="btn-accion-tabla btn-accion-eliminar" title="Eliminar proyecto">
                                                    <i class="fas fa-trash-alt"></i> Eliminar
                                                </button>
                                            </form>
                                            <?php if ($p['estado'] == 'rechazado'): ?>
                                                <a href="reenviar.php?id=<?php echo $p['id_articulo']; ?>" class="btn-accion-tabla btn-accion-reenviar" onclick="return confirm('¿Reenviar este trabajo para aprobación?')" title="Reenviar trabajo">
                                                    <i class="fas fa-paper-plane"></i> Reenviar
                                                </a>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td data-label="Estado">
                                    <?php
                                    $estado = $p['estado'];
                                    $badge_class = '';
                                    if ($estado == 'pendiente') $badge_class = 'warning';
                                    elseif ($estado == 'aprobado') $badge_class = 'success';
                                    elseif ($estado == 'rechazado') $badge_class = 'danger';
                                    ?>
                                    <span class="badge bg-<?php echo $badge_class; ?>"><?php echo ucfirst($estado); ?></span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>iv>
        </div>
    </div>
     <!-- Modal para ver detalles de patrocinadores aceptados -->
    <div class="modal fade" id="modalVerPatrocinadoresDetalle" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content" style="border-radius: 20px; overflow: hidden;">
                <div class="modal-header" style="background: linear-gradient(135deg, #28a745, #1e7e34); color: white;">
                    <h5 class="modal-title">
                        <i class="fas fa-hand-holding-heart me-2"></i>
                        Patrocinadores del proyecto: <span id="modalProyectoTitulo"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="modalPatrocinadoresContent">
                    <div class="text-center p-4">
                        <div class="spinner-border text-success" role="status">
                            <span class="visually-hidden">Cargando...</span>
                        </div>
                        <p class="mt-2">Cargando información de patrocinadores...</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
    <script>
        $(document).ready(function() {
            $('#tabla-proyectos').DataTable({
                language: { url: '//cdn.datatables.net/plug-ins/1.11.5/i18n/es-ES.json' },
                order: [[0, 'desc']],
                pageLength: 10
            });
        });

        function verProyecto(id) {
            window.location.href = 'ver_proyecto.php?id=' + id;
        }
        function editarProyecto(id) {
            window.location.href = 'editar_proyecto.php?id=' + id;
        }
    </script>
    
    <script>
        function cargarPatrocinadoresDetalle(btn) {
            var idArticulo = btn.getAttribute('data-id');
            var titulo = btn.getAttribute('data-titulo');
            
            var tituloElem = document.getElementById('modalProyectoTitulo');
            var contentElem = document.getElementById('modalPatrocinadoresContent');
            
            if (tituloElem) tituloElem.textContent = titulo;
            if (contentElem) {
                contentElem.innerHTML = `
                    <div class="text-center p-4">
                        <div class="spinner-border text-success" role="status">
                            <span class="visually-hidden">Cargando...</span>
                        </div>
                        <p class="mt-2 text-muted">Cargando información de patrocinadores...</p>
                    </div>
                `;
            }
            
            var url = 'ajax/obtener_patrocinadores.php?id=' + idArticulo;
            
            fetch(url)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('HTTP error ' + response.status);
                    }
                    return response.json();
                })
                .then(data => {
                    if (!contentElem) return;
                    if (data.success && data.patrocinadores && data.patrocinadores.length > 0) {
                        let html = '<div class="row g-3">';
                        data.patrocinadores.forEach(patro => {
                            html += `
                                <div class="col-md-6">
                                    <div class="card border-success shadow-sm h-100">
                                        <div class="card-body">
                                            <div class="d-flex align-items-center mb-3">
                                                <div class="bg-success text-white rounded-circle p-3 me-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px;">
                                                    <i class="fas fa-building"></i>
                                                </div>
                                                <div>
                                                    <h6 class="card-title mb-0 fw-bold">${escapeHtml(patro.nombre_empresa)}</h6>
                                                    <small class="text-muted">
                                                        <i class="fas fa-user me-1"></i>${escapeHtml(patro.nombre)} ${escapeHtml(patro.apellidos || '')}
                                                    </small>
                                                </div>
                                            </div>
                                            <div class="small">
                                                <div class="mb-2">
                                                    <i class="fas fa-envelope text-success me-2"></i>
                                                    <a href="mailto:${escapeHtml(patro.correo)}" class="text-decoration-none">${escapeHtml(patro.correo)}</a>
                                                </div>
                                                <div class="mb-2 text-muted">
                                                    <i class="fas fa-calendar-check text-success me-2"></i>
                                                    Patrocinio aceptado: ${formatDate(patro.fecha_respuesta)}
                                                </div>
                                                ${patro.comentarios_empresa ? `
                                                <div class="mt-2">
                                                    <i class="fas fa-comment text-success me-1"></i> <strong>Mensaje de la empresa:</strong>
                                                    <div class="p-2 bg-light rounded mt-1 border">
                                                        "${escapeHtml(patro.comentarios_empresa)}"
                                                    </div>
                                                </div>
                                                ` : ''}
                                            </div>
                                        </div>
                                        <div class="card-footer bg-light border-top-0 d-flex justify-content-between align-items-center">
                                            <span class="badge bg-success"><i class="fas fa-gem me-1"></i>Patrocinador Oficial</span>
                                        </div>
                                    </div>
                                </div>
                            `;
                        });
                        html += '</div>';
                        contentElem.innerHTML = html;
                    } else {
                        contentElem.innerHTML = `
                            <div class="alert alert-info text-center my-3">
                                <i class="fas fa-info-circle fa-2x mb-2"></i>
                                <p class="mb-0">No hay patrocinadores aceptados para este proyecto.</p>
                            </div>
                        `;
                    }
                })
                .catch(error => {
                    console.error('Error detallado:', error);
                    if (contentElem) {
                        contentElem.innerHTML = `
                            <div class="alert alert-danger text-center my-3">
                                <i class="fas fa-exclamation-triangle fa-2x mb-2"></i>
                                <p class="mb-1">Error al cargar los patrocinadores: ${error.message}</p>
                                <small class="d-block text-muted">Verifica que el archivo ajax/obtener_patrocinadores.php existe y responde correctamente.</small>
                            </div>
                        `;
                    }
                });
        }
        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        function formatDate(dateString) {
            if (!dateString) return 'N/A';
            const date = new Date(dateString);
            return date.toLocaleDateString('es-MX');
        }
    </script>
    <script>
        function marcarNotificacion(id) {
            fetch('notificaciones/marcar_leida.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'id=' + id
            });
        }
        function eliminarNotificacion(id, btnElement) {
            event.stopPropagation();
            
            if (!confirm('¿Eliminar esta notificación?')) return;
            
            const item = btnElement.closest('.notificacion-item');
            if (!item) return;
            
            const dropdownMenu = document.querySelector('.notificacion-dropdown');
            const badge = document.querySelector('.notificacion-badge');
            
            item.style.transition = 'all 0.2s ease';
            item.style.opacity = '0';
            item.style.transform = 'translateX(20px)';
            
            fetch('notificaciones/eliminar.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'id=' + id
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    setTimeout(() => {
                        const divider = item.nextElementSibling;
                        item.remove();
                        if (divider && divider.tagName === 'HR') divider.remove();
                        
                        const notificacionesRestantes = document.querySelectorAll('.notificacion-item').length;
                        
                        if (notificacionesRestantes === 0) {
                            if (badge) badge.remove();
                            
                            if (dropdownMenu && !dropdownMenu.querySelector('.no-notificaciones')) {
                                const remainingDividers = dropdownMenu.querySelectorAll('hr');
                                remainingDividers.forEach(hr => hr.remove());
                                
                                const emptyMessage = document.createElement('li');
                                emptyMessage.className = 'no-notificaciones';
                                emptyMessage.innerHTML = '<i class="fas fa-inbox"></i>No hay notificaciones';
                                
                                const header = dropdownMenu.querySelector('.dropdown-header');
                                if (header) {
                                    header.insertAdjacentElement('afterend', emptyMessage);
                                }
                            }
                        } else {
                            if (badge) badge.textContent = notificacionesRestantes;
                        }
                    }, 200);
                } else {
                    alert('Error al eliminar la notificación');
                    item.style.opacity = '1';
                    item.style.transform = '';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error de conexión');
                item.style.opacity = '1';
                item.style.transform = '';
            });
        }
    </script>
</body>
</html>