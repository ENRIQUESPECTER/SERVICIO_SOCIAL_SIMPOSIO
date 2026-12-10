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

$id_proyecto = isset($_GET['id']) ? intval($_GET['id']) : 0;
if (!$id_proyecto) {
    header('Location: mis_proyectos.php');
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
$tipo_usuario = $usuario['tipo_usuario'];
$id_especifico = obtener_id_especifico($usuario);

// Obtener información del proyecto
$stmt = $conexion->prepare("
    SELECT a.*, e.titulo as nombre_evento, e.fecha as fecha_evento
    FROM articulo a
    LEFT JOIN evento e ON a.id_evento = e.id_evento
    WHERE a.id_articulo = ?
");
$stmt->bind_param("i", $id_proyecto);
$stmt->execute();
$proyecto = $stmt->get_result()->fetch_assoc();

if (!$proyecto) {
    header('Location: mis_proyectos.php');
    exit;
}

// Obtener participantes internos (alumnos y docentes)
$participantes = [];

// Alumnos
$stmt = $conexion->prepare("
    SELECT u.nombre, u.apellidos, u.correo, u.tipo_usuario,
           a.matricula, a.carrera, aa.rol
    FROM articulo_alumno aa
    JOIN alumno a ON aa.id_alumno = a.id_alumno
    JOIN usuario u ON a.id_usuario = u.id_usuario
    WHERE aa.id_articulo = ?
    ORDER BY aa.rol DESC, u.nombre
");
$stmt->bind_param("i", $id_proyecto);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $participantes[] = $row;
}

// Docentes
$stmt = $conexion->prepare("
    SELECT u.nombre, u.apellidos, u.correo, u.tipo_usuario,
           d.especialidad, d.grado_academico, 'autor' as rol
    FROM articulo_docente ad
    JOIN docente d ON ad.id_docente = d.id_docente
    JOIN usuario u ON d.id_usuario = u.id_usuario
    WHERE ad.id_articulo = ?
");
$stmt->bind_param("i", $id_proyecto);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $participantes[] = $row;
}

// Si hay id_usuario en articulo (empresa), agregarlo
if ($proyecto['id_usuario']) {
    $stmt = $conexion->prepare("
        SELECT u.nombre, u.apellidos, u.correo, u.tipo_usuario,
               e.nombre_empresa
        FROM usuario u
        LEFT JOIN empresa e ON u.id_usuario = e.id_usuario
        WHERE u.id_usuario = ?
    ");
    $stmt->bind_param("i", $proyecto['id_usuario']);
    $stmt->execute();
    $empresa = $stmt->get_result()->fetch_assoc();
    if ($empresa) {
        $empresa['rol'] = 'autor';
        $participantes[] = $empresa;
    }
}

// Obtener coautores externos
$coautores_externos = [];
$stmt = $conexion->prepare("SELECT * FROM coautor_externo WHERE id_articulo = ? ORDER BY nombre");
$stmt->bind_param("i", $id_proyecto);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $coautores_externos[] = $row;
}

// Obtener actividad (horario) asociada
$actividad = null;
$stmt = $conexion->prepare("
    SELECT ae.*, s.nombre as salon 
    FROM actividad_evento ae 
    LEFT JOIN salones s ON ae.id_salon = s.id_salon 
    WHERE ae.id_articulo = ? 
    LIMIT 1
");
$stmt->bind_param("i", $id_proyecto);
$stmt->execute();
$actividad = $stmt->get_result()->fetch_assoc();

// Obtener imágenes
$imagenes = [];
$stmt = $conexion->prepare("
    SELECT * FROM proyecto_imagen 
    WHERE id_articulo = ? 
    ORDER BY es_principal DESC, fecha_subida DESC
");
$stmt->bind_param("i", $id_proyecto);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $imagenes[] = $row;
}

// Determinar el tipo de trabajo para estilos
$tipo_trabajo = strtolower($proyecto['tipo_trabajo'] ?? 'ponencia');
$colores_tipo = [
    'cartel'    => ['bg' => '#ffc107', 'icon' => 'fa-image', 'texto' => 'Cartel'],
    'ponencia'  => ['bg' => '#17a2b8', 'icon' => 'fa-chalkboard-teacher', 'texto' => 'Ponencia'],
    'taller'    => ['bg' => '#28a745', 'icon' => 'fa-tools', 'texto' => 'Taller'],
    'prototipo' => ['bg' => '#6f42c1', 'icon' => 'fa-cube', 'texto' => 'Prototipo']
];
$color_tipo = $colores_tipo[$tipo_trabajo] ?? $colores_tipo['ponencia'];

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
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/lightbox2/2.11.3/css/lightbox.min.css">
    <link rel="stylesheet" href="Css/interfaz_usuario.css">
    <title>Ver Proyecto - SIMPOSIO</title>
    <style>
        .proyecto-container { max-width: 1000px; margin: 100px auto; padding: 0 20px; }
        .proyecto-card { background: white; border-radius: 20px; box-shadow: 0 10px 40px rgba(0,0,0,0.1); overflow: hidden; }
        .proyecto-header { background: linear-gradient(135deg, #293e6b, #1a2b4a); color: white; padding: 30px; position: relative; }
        .proyecto-header h2 { margin: 0; font-size: 2rem; padding-right: 100px; }
        .tipo-badge { position: absolute; top: 30px; right: 30px; padding: 10px 20px; border-radius: 30px; background: <?php echo $color_tipo['bg']; ?>; color: white; display: flex; align-items: center; gap: 10px; }
        .proyecto-body { padding: 40px; }
        .info-seccion { background: #f8f9fa; border-radius: 15px; padding: 25px; margin-bottom: 25px; border: 1px solid #e9ecef; }
        .info-seccion h4 { color: #293e6b; margin-bottom: 20px; border-bottom: 2px solid #293e6b; padding-bottom: 10px; }
        .participante-card { background: white; border-radius: 10px; padding: 15px; margin-bottom: 10px; border-left: 4px solid #293e6b; }
        .participante-nombre { font-weight: 600; color: #293e6b; }
        .rol-autor { background: #293e6b; color: white; display: inline-block; padding: 3px 10px; border-radius: 15px; font-size: 0.8rem; }
        .rol-coautor { background: #6c757d; color: white; display: inline-block; padding: 3px 10px; border-radius: 15px; font-size: 0.8rem; }
        .imagen-principal { width: 100%; height: 400px; object-fit: cover; border-radius: 15px; cursor: pointer; border: 3px solid #293e6b; }
        .imagenes-secundarias { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px,1fr)); gap: 15px; margin-top: 20px; }
        .imagen-secundaria { width: 100%; height: 120px; object-fit: cover; border-radius: 10px; cursor: pointer; border: 2px solid #dee2e6; }
        .no-imagenes { background: #f8f9fa; border-radius: 15px; padding: 40px; text-align: center; color: #6c757d; border: 2px dashed #dee2e6; }
        .horario-card { background: #e8f5e9; border-radius: 10px; padding: 15px; border-left: 4px solid #28a745; }
        .btn-volver { background: #6c757d; color: white; padding: 12px 30px; border-radius: 10px; text-decoration: none; display: inline-flex; align-items: center; gap: 10px; }
        .btn-editar { background: #ffc107; color: black; padding: 12px 30px; border-radius: 10px; text-decoration: none; display: inline-flex; align-items: center; gap: 10px; }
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
                                <li><a class="dropdown-item" href="mis_proyectos.php"><i class="fas fa-project-diagram me-2"></i>Mis Proyectos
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
                                    <li>
                                        <a class="dropdown-item" href="revisiones.php"><i class="fas fa-tasks me-2"></i>Mis revisiones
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

    <div class="proyecto-container">
        <div class="proyecto-card">
            <div class="proyecto-header">
                <h2><i class="fas fa-file-alt me-3"></i><?php echo htmlspecialchars($proyecto['titulo']); ?></h2>
                <div class="tipo-badge">
                    <i class="fas <?php echo $color_tipo['icon']; ?>"></i>
                    <?php echo $color_tipo['texto']; ?>
                </div>
            </div>
            <div class="proyecto-body">
                <!-- Galería -->
                <div class="info-seccion">
                    <h4><i class="fas fa-images me-2"></i>Galería</h4>
                    <?php if (empty($imagenes)): ?>
                        <div class="no-imagenes">
                            <i class="fas fa-image"></i>
                            <h5>Sin imágenes</h5>
                        </div>
                    <?php else: 
                        $principal = array_filter($imagenes, fn($img) => $img['es_principal']);
                        $principal = reset($principal) ?: $imagenes[0];
                        $otras = array_filter($imagenes, fn($img) => $img['id_imagen'] != $principal['id_imagen']);
                    ?>
                        <a href="uploads/proyectos/<?php echo $principal['nombre_archivo']; ?>" data-lightbox="proyecto">
                            <img src="uploads/proyectos/<?php echo $principal['nombre_archivo']; ?>" class="imagen-principal">
                        </a>
                        <?php if (!empty($otras)): ?>
                        <div class="imagenes-secundarias">
                            <?php foreach ($otras as $img): ?>
                            <a href="uploads/proyectos/<?php echo $img['nombre_archivo']; ?>" data-lightbox="proyecto">
                                <img src="uploads/proyectos/<?php echo $img['nombre_archivo']; ?>" class="imagen-secundaria">
                            </a>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <!-- Información general -->
                <div class="info-seccion">
                    <h4><i class="fas fa-info-circle me-2"></i>Información general</h4>
                    <p><strong>ID:</strong> #<?php echo $proyecto['id_articulo']; ?></p>
                    <p><strong>Evento:</strong> <?php echo htmlspecialchars($proyecto['nombre_evento'] ?? 'No asignado'); ?></p>
                    <p><strong>Categoría:</strong> <?php echo htmlspecialchars($proyecto['categoria'] ?? 'Sin categoría'); ?></p>
                    <p><strong>Fecha de registro:</strong> <?php echo date('d/m/Y H:i', strtotime($proyecto['fecha_registro'])); ?></p>
                    <p><strong>Estado:</strong> 
                        <span class="badge bg-<?php echo $proyecto['estado'] == 'aprobado' ? 'success' : ($proyecto['estado'] == 'rechazado' ? 'danger' : 'warning'); ?>">
                            <?php echo ucfirst($proyecto['estado']); ?>
                        </span>
                    </p>
                    <?php if ($proyecto['estado'] == 'rechazado'): ?>
                        <div class="alert alert-danger mt-3">
                            <strong><i class="fas fa-info-circle"></i> Tu trabajo fue rechazado.</strong><br>
                            Observaciones del revisor:
                            <ul>
                            <?php
                            $stmt_det = $conexion->prepare("SELECT criterio, detalle FROM revision_detalles WHERE id_articulo = ?");
                            $stmt_det->bind_param("i", $id_proyecto);
                            $stmt_det->execute();
                            $detalles = $stmt_det->get_result();
                            if ($detalles->num_rows > 0):
                                while ($det = $detalles->fetch_assoc()):
                                    echo "<li><strong>" . htmlspecialchars($det['criterio']) . ":</strong> " . nl2br(htmlspecialchars($det['detalle'])) . "</li>";
                                endwhile;
                            else:
                                echo "<li>No hay observaciones detalladas.</li>";
                            endif;
                            ?>
                            </ul>
                            <p>Puedes corregir los aspectos señalados y reenviar el trabajo usando el botón "Reenviar para aprobación".</p>
                        </div>
                    <?php endif; ?>
                    <?php if ($proyecto['estado'] == 'pendiente'): ?>
                        <div class="alert alert-warning mt-3">
                            <strong><i class="fas fa-info-circle"></i> Tu trabajo esta pendiente de revisión.</strong><br>
                            Observaciones del revisor:
                            <ul>
                            <?php
                            $stmt_det = $conexion->prepare("SELECT criterio, detalle FROM revision_detalles WHERE id_articulo = ?");
                            $stmt_det->bind_param("i", $id_proyecto);
                            $stmt_det->execute();
                            $detalles = $stmt_det->get_result();
                            if ($detalles->num_rows > 0):
                                while ($det = $detalles->fetch_assoc()):
                                    echo "<li><strong>" . htmlspecialchars($det['criterio']) . ":</strong> " . nl2br(htmlspecialchars($det['detalle'])) . "</li>";
                                endwhile;
                            else:
                                echo "<li>No hay observaciones detalladas.</li>";
                            endif;
                            ?>
                            </ul>
                            <p>Espera a que el trabajo sea evaluado y aprobado o rechazado según sea el caso.</p>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Horario (si existe) -->
                <?php if ($actividad): ?>
                <div class="info-seccion">
                    <h4><i class="fas fa-clock me-2"></i>Horario de presentación</h4>
                    <div class="horario-card">
                        <p><strong>Fecha:</strong> <?php echo date('d/m/Y', strtotime($actividad['fecha'])); ?></p>
                        <p><strong>Hora:</strong> <?php echo substr($actividad['hora_inicio'],0,5); ?> - <?php echo substr($actividad['hora_fin'],0,5); ?></p>
                        <?php if (!empty($actividad['salon'])): ?>
                        <p><strong>Salón:</strong> <?php echo htmlspecialchars($actividad['salon']); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Resumen -->
                <div class="info-seccion">
                    <h4><i class="fas fa-align-left me-2"></i>Resumen</h4>
                    <p><?php echo nl2br(htmlspecialchars($proyecto['resumen'] ?? 'Sin resumen')); ?></p>
                </div>

                <!-- Participantes internos -->
                <?php if (!empty($participantes)): ?>
                <div class="info-seccion">
                    <h4><i class="fas fa-users me-2"></i>Participantes</h4>
                    <?php foreach ($participantes as $p): ?>
                    <div class="participante-card">
                        <div class="participante-nombre">
                            <i class="fas fa-<?php echo $p['tipo_usuario'] == 'alumno' ? 'user-graduate' : ($p['tipo_usuario'] == 'docente' ? 'chalkboard-teacher' : 'building'); ?> me-2"></i>
                            <?php echo htmlspecialchars($p['nombre'] . ' ' . ($p['apellidos'] ?? '')); ?>
                            <span class="badge bg-secondary"><?php echo ucfirst($p['tipo_usuario']); ?></span>
                        </div>
                        <p class="mb-1"><i class="fas fa-envelope me-2"></i><?php echo htmlspecialchars($p['correo']); ?></p>
                        <?php if ($p['tipo_usuario'] == 'alumno' && !empty($p['matricula'])): ?>
                            <p class="mb-1"><i class="fas fa-id-card me-2"></i>Matrícula: <?php echo htmlspecialchars($p['matricula']); ?></p>
                        <?php elseif ($p['tipo_usuario'] == 'docente' && !empty($p['grado_academico'])): ?>
                            <p class="mb-1"><i class="fas fa-award me-2"></i><?php echo htmlspecialchars($p['grado_academico']); ?></p>
                        <?php elseif ($p['tipo_usuario'] == 'empresa' && !empty($p['nombre_empresa'])): ?>
                            <p class="mb-1"><i class="fas fa-briefcase me-2"></i><?php echo htmlspecialchars($p['nombre_empresa']); ?></p>
                        <?php endif; ?>
                        <span class="<?php echo ($p['rol'] ?? 'autor') == 'autor' ? 'rol-autor' : 'rol-coautor'; ?>">
                            <i class="fas fa-<?php echo ($p['rol'] ?? 'autor') == 'autor' ? 'crown' : 'user-friends'; ?> me-1"></i>
                            <?php echo ucfirst($p['rol'] ?? 'autor'); ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- Coautores externos -->
                <?php if (!empty($coautores_externos)): ?>
                <div class="info-seccion">
                    <h4><i class="fas fa-user-tie me-2"></i>Coautores externos</h4>
                    <?php foreach ($coautores_externos as $ce): ?>
                    <div class="participante-card" style="border-left-color: #6c757d;">
                        <p><strong><?php echo htmlspecialchars($ce['nombre']); ?></strong></p>
                        <?php if (!empty($ce['email'])): ?>
                        <p><i class="fas fa-envelope me-2"></i><?php echo htmlspecialchars($ce['email']); ?></p>
                        <?php endif; ?>
                        <?php if (!empty($ce['institucion'])): ?>
                        <p><i class="fas fa-university me-2"></i><?php echo htmlspecialchars($ce['institucion']); ?></p>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- ========== SECCIÓN DE PATROCINADORES ========== -->
                <?php
                $patrocinadores = obtener_patrocinadores_proyecto($conexion, $id_proyecto);
                if ($patrocinadores->num_rows > 0):
                ?>
                <div class="info-seccion">
                    <h4><i class="fas fa-hand-holding-heart me-2"></i>Patrocinadores del Proyecto</h4>
                    <div class="row">
                        <?php while ($patro = $patrocinadores->fetch_assoc()): ?>
                        <div class="col-md-4 col-lg-3 mb-3">
                            <div class="card border-success h-100 text-center">
                                <div class="card-body">
                                    <div class="bg-success rounded-circle p-3 mx-auto mb-3" style="width: 60px; height: 60px;">
                                        <i class="fas fa-building text-white fa-2x"></i>
                                    </div>
                                    <h6 class="card-title mb-1"><?php echo htmlspecialchars($patro['nombre_empresa']); ?></h6>
                                    <small class="text-muted">
                                        <?php echo htmlspecialchars($patro['nombre'] . ' ' . $patro['apellidos']); ?>
                                    </small>
                                    <div class="mt-2">
                                        <i class="fas fa-envelope text-success me-1"></i>
                                        <small><?php echo htmlspecialchars($patro['correo']); ?></small>
                                    </div>
                                </div>
                                <div class="card-footer bg-transparent border-success">
                                    <span class="badge bg-success"><i class="fas fa-gem me-1"></i>Patrocinador Oficial</span>
                                </div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Botones de acción -->
                <div class="d-flex justify-content-between align-items-center">
                    <?php if (!es_empresa()): ?>
                        <!-- Alumnos y docentes: Volver a la lista de sus proyectos -->
                        <a href="mis_proyectos.php" class="btn-volver">
                            <i class="fas fa-arrow-left me-2"></i>Volver a Mis Proyectos
                        </a>
                    <?php else: ?>
                        <!-- Empresas: Volver al inicio (donde está el dashboard) -->
                        <div class="d-flex gap-2">
                            <a href="simposio.php" class="btn-volver">
                                <i class="fas fa-arrow-left me-2"></i>Volver al Inicio
                            </a>
                            <a href="patrocinar_proyectos.php" class="btn btn-outline-success">
                                <i class="fas fa-search me-2"></i>Buscar más proyectos
                            </a>
                        </div>
                    <?php endif; ?>
                    
                    <div>
                        <?php if (!es_empresa()): ?>
                            <!-- Solo alumnos y docentes pueden editar -->
                             <?php if($proyecto['id_usuario'] == $_SESSION{'id_usuario'}): ?>
                            <a href="editar_proyecto.php?id=<?php echo $id_proyecto; ?>" class="btn-editar">
                                <i class="fas fa-edit me-2"></i>Editar
                            </a>
                            <?php endif; ?>
                        <?php else: ?>
                            <!-- Empresas: Botón para patrocinar si aplica -->
                            <?php
                            $id_empresa_actual = null;
                            $stmt = $conexion->prepare("SELECT id_empresa FROM empresa WHERE id_usuario = ?");
                            $stmt->bind_param("i", $_SESSION['id_usuario']);
                            $stmt->execute();
                            $empresa_data = $stmt->get_result()->fetch_assoc();
                            if ($empresa_data) {
                                $id_empresa_actual = $empresa_data['id_empresa'];
                            }
                            
                            $ya_patrocinado = false;
                            if ($id_empresa_actual) {
                                $stmt = $conexion->prepare("SELECT COUNT(*) FROM patrocinios WHERE id_articulo = ? AND id_empresa = ? AND estado != 'rechazado'");
                                $stmt->bind_param("ii", $id_proyecto, $id_empresa_actual);
                                $stmt->execute();
                                $ya_patrocinado = $stmt->get_result()->fetch_row()[0] > 0;
                            }
                            ?>
                            <?php if (!$ya_patrocinado && $proyecto['estado'] == 'aprobado'): ?>
                                <a href="patrocinar_proyectos.php" class="btn btn-success">
                                    <i class="fas fa-hand-holding-usd me-2"></i>Patrocinar este proyecto
                                </a>
                            <?php elseif ($ya_patrocinado): ?>
                                <button class="btn btn-secondary" disabled>
                                    <i class="fas fa-check me-2"></i>Patrocinio Solicitado
                                </button>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/lightbox2/2.11.3/js/lightbox.min.js"></script>
    <script>
        lightbox.option({ 'resizeDuration': 200, 'wrapAround': true, 'albumLabel': 'Imagen %1 de %2' });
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