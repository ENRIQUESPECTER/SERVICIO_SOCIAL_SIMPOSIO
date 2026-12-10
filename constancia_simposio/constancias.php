<?php
session_start();
include 'config/database.php';
require_once '../includes/conexion.php';
require_once '../includes/auth.php';
require_once '../includes/funciones.php';
require_once '../includes/notificaciones.php';

// Verificar si el usuario está logueado
if (!esta_logeado()) {
    header('Location: ../login.php');
    exit;
}

$id_usuario = $_SESSION['id_usuario'];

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
$stmt->bind_param("i", $id_usuario);
$stmt->execute();
$usuario = $stmt->get_result()->fetch_assoc();

if (!$usuario) {
    die("Usuario no encontrado");
}

$tipo_usuario = $usuario['tipo_usuario'];
$id_especifico = obtener_id_especifico($usuario);

// Conectar con la base de datos de constancias para consultar estados
$database = new Database();
$db = $database->getConnection();

// Obtener todos los eventos donde el usuario ha participado con al menos 1 trabajo
$sql_eventos_participante = "
    SELECT DISTINCT e.id_evento, e.titulo, e.descripcion, e.fecha, e.hora_inicio, e.hora_fin, e.anio
    FROM evento e
    JOIN articulo a ON e.id_evento = a.id_evento
    WHERE a.id_usuario = ? 
       OR a.id_articulo IN (
           SELECT aa.id_articulo 
           FROM articulo_alumno aa 
           JOIN alumno al ON aa.id_alumno = al.id_alumno 
           WHERE al.id_usuario = ?
       )
       OR a.id_articulo IN (
           SELECT ad.id_articulo 
           FROM articulo_docente ad 
           JOIN docente doc ON ad.id_docente = doc.id_docente 
           WHERE doc.id_usuario = ?
       )
    ORDER BY e.fecha DESC
";
$stmt_eventos = $conexion->prepare($sql_eventos_participante);
$stmt_eventos->bind_param("iii", $id_usuario, $id_usuario, $id_usuario);
$stmt_eventos->execute();
$res_eventos = $stmt_eventos->get_result();

$eventos_finalizados = [];
$eventos_en_curso = [];
$ahora = time();

while ($ev = $res_eventos->fetch_assoc()) {
    $fecha_hora_fin = strtotime($ev['fecha'] . ' ' . ($ev['hora_fin'] ?? '23:59:59'));
    $ha_finalizado = ($fecha_hora_fin <= $ahora);

    // Obtener los trabajos del usuario en este evento
    $stmt_trabajos = $conexion->prepare("
        SELECT a.id_articulo, a.titulo, a.tipo_trabajo, a.categoria, a.estado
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
                JOIN docente doc ON ad.id_docente = doc.id_docente 
                WHERE doc.id_usuario = ?
            )
        )
    ");
    $stmt_trabajos->bind_param("iiii", $ev['id_evento'], $id_usuario, $id_usuario, $id_usuario);
    $stmt_trabajos->execute();
    $res_trabajos = $stmt_trabajos->get_result();
    $trabajos = [];
    while ($t = $res_trabajos->fetch_assoc()) {
        $trabajos[] = $t;
    }
    $ev['trabajos'] = $trabajos;

    // Consultar estado de solicitud de constancia si existe
    $ev['solicitud_constancia'] = null;
    if ($db) {
        $query_sol = "SELECT id, estado, fecha_solicitud, fecha_aprobacion, observaciones FROM solicitudes_constancias WHERE email = :email AND nombre_conferencia = :evento ORDER BY fecha_solicitud DESC LIMIT 1";
        $stmt_sol = $db->prepare($query_sol);
        $stmt_sol->execute([
            ':email' => $usuario['correo'],
            ':evento' => $ev['titulo']
        ]);
        $ev['solicitud_constancia'] = $stmt_sol->fetch(PDO::FETCH_ASSOC);
    }

    if ($ha_finalizado) {
        $eventos_finalizados[] = $ev;
    } else {
        $eventos_en_curso[] = $ev;
    }
}

// Revisiones docentes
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

// Notificaciones navbar
$total_notificaciones = contar_notificaciones_no_leidas($conexion, $_SESSION['id_usuario']);
$notificaciones_no_leidas = obtener_notificaciones_no_leidas($conexion, $_SESSION['id_usuario'], 5);
$ultimas_notificaciones = obtener_notificaciones($conexion, $_SESSION['id_usuario'], 0, 10);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Constancias de Participación - SIMPOSIO</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.8.1/css/all.css">
    <link rel="stylesheet" href="../Css/interfaz_usuario.css">
    <style>
        body {
            background-color: #f4f7f6;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            padding-top: 5.5rem;
        }
        .main-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.06);
            border: none;
            padding: 2rem;
            margin-bottom: 2rem;
        }
        .evento-card {
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1.2rem;
            background: #ffffff;
            transition: all 0.2s ease;
        }
        .evento-card:hover {
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            border-color: #cbd5e1;
        }
        .btn-solicitar {
            background-color: #293e6b;
            color: white;
            border-radius: 25px;
            padding: 0.5rem 1.4rem;
            font-weight: 600;
            border: none;
            transition: all 0.2s;
        }
        .btn-solicitar:hover {
            background-color: #1a2a4a;
            color: #fff;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.15);
        }
        .badge-status {
            font-size: 0.85rem;
            padding: 0.45rem 0.8rem;
            border-radius: 20px;
        }
        .trabajo-tag {
            background: #f1f5f9;
            color: #334155;
            padding: 4px 10px;
            border-radius: 8px;
            display: inline-block;
            font-size: 0.8rem;
            margin-top: 4px;
            margin-right: 4px;
            border: 1px solid #e2e8f0;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark fixed-top" id="mainNav" style="background-color: #293e6b;">
        <div class="container-fluid">
            <a class="navbar-brand" href="../simposio.php">
                <i class="fas fa-calculator me-2"></i>SIMPOSIO FESC C4
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item"><a class="nav-link" href="../simposio.php"><i class="fas fa-home me-1"></i>Simposio</a></li>
                    <li class="nav-item"><a class="nav-link" href="../convocatoria.php"><i class="fas fa-scroll me-1"></i>Convocatoria</a></li>
                    <li class="nav-item"><a class="nav-link" href="../ponencias.php"><i class="fas fa-chalkboard me-1"></i>Ponencias</a></li>
                    <li class="nav-item"><a class="nav-link" href="../programa/index_programa.php"><i class="fas fa-calendar me-1"></i>Programa</a></li>
                    <?php if (esta_logeado()): ?>
                        <?php if (es_empresa()): ?>
                            <li class="nav-item"><a class="nav-link" href="../patrocinar_proyectos.php"><i class="fas fa-hand-holding-usd me-2"></i>Patrocinar</a></li>
                        <?php endif; ?>
                        <?php if (es_alumno() || es_docente()): ?>
                            <li class="nav-item"><a class="nav-link" href="../mis_proyectos.php"><i class="fas fa-project-diagram me-1"></i>Mis Proyectos</a></li>
                            <li class="nav-item"><a class="nav-link" href="../registrar_trabajos.php"><i class="fas fa-upload me-1"></i>Registrar Trabajo</a></li>
                        <?php endif; ?>
                        <!-- Dropdown Notificaciones -->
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
                                            <a href="../notificaciones/marcar_todas.php" class="text-decoration-none small me-2">Marcar todas</a>
                                        <?php endif; ?>
                                        <a href="../notificaciones/ver_todas.php" class="text-decoration-none small">Ver todas</a>
                                    </div>
                                </li>
                                <li><hr class="dropdown-divider m-0"></li>
                                <?php if ($total_notificaciones == 0 && $ultimas_notificaciones->num_rows == 0): ?>
                                    <li class="no-notificaciones"><i class="fas fa-inbox"></i> No hay notificaciones</li>
                                <?php else: ?>
                                    <?php 
                                    $notif_items = [];
                                    if ($notificaciones_no_leidas) {
                                        while ($notif = $notificaciones_no_leidas->fetch_assoc()) $notif_items[] = $notif;
                                    }
                                    if ($ultimas_notificaciones) {
                                        $ultimas_notificaciones->data_seek(0);
                                        while ($notif = $ultimas_notificaciones->fetch_assoc()) {
                                            if ($notif['leida'] == 1 && count($notif_items) < 10) $notif_items[] = $notif;
                                        }
                                    }
                                    foreach (array_slice($notif_items, 0, 10) as $notif): 
                                    ?>
                                        <li class="dropdown-item notificacion-item" data-id="<?php echo $notif['id_notificacion']; ?>">
                                            <div class="d-flex align-items-start">
                                                <div class="me-3 flex-shrink-0">
                                                    <i class="fas <?php echo $notif['icono'] ?? 'fa-bell'; ?> text-<?php echo $notif['tipo'] == 'success' ? 'success' : ($notif['tipo'] == 'danger' ? 'danger' : 'primary'); ?>"></i>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <div class="fw-bold small"><?php echo htmlspecialchars($notif['titulo']); ?></div>
                                                    <div class="small text-muted"><?php echo htmlspecialchars($notif['mensaje']); ?></div>
                                                </div>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </ul>
                        </li>
                        <!-- Dropdown Usuario -->
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                                <i class="fas fa-user-circle me-1"></i> <?php echo htmlspecialchars($_SESSION['nombre'] ?? 'Usuario'); ?>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item" href="../perfil.php"><i class="fas fa-id-card me-2"></i>Mi Perfil</a></li>
                                <?php if (es_alumno() || es_docente()): ?>
                                <li><a class="dropdown-item" href="../mis_proyectos.php"><i class="fas fa-project-diagram me-2"></i>Mis Proyectos</a></li>
                                <li><a class="dropdown-item active" href="constancias.php"><i class="fas fa-certificate me-2"></i>Mis Constancias</a></li>
                                <?php endif; ?>
                                <?php if (es_docente()): ?>
                                    <li><a class="dropdown-item" href="../revisiones.php"><i class="fas fa-tasks me-2"></i>Mis Revisiones</a></li>
                                <?php endif; ?>
                                <li><a class="dropdown-item" href="../notificaciones/preferencias.php"><i class="fas fa-bell me-2"></i>Preferencias</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Cerrar sesión</a></li>
                            </ul>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Contenedor Principal -->
    <div class="container py-4" style="max-width: 900px;">
        <div class="main-card">
            <div class="d-flex align-items-center mb-3">
                <div class="bg-primary text-white p-3 rounded-circle me-3">
                    <i class="fas fa-certificate fa-2x"></i>
                </div>
                <div>
                    <h2 class="fw-bold text-dark mb-0">Solicitud de Constancias de Participación</h2>
                    <p class="text-muted mb-0">
                        Participante: <strong><?php echo htmlspecialchars($usuario['nombre'] . ' ' . $usuario['apellidos']); ?></strong> (<?php echo htmlspecialchars($usuario['correo']); ?>)
                    </p>
                </div>
            </div>
            
            <div class="alert alert-info d-flex align-items-center mb-4" role="alert">
                <i class="fas fa-info-circle fa-lg me-3"></i>
                <div>
                    <strong>Requisitos para solicitar constancia:</strong> El sistema procesa tus datos automáticamente sin necesidad de llenar formularios. Únicamente debes haber <strong>registrado al menos un trabajo</strong> en un evento que ya haya <strong>finalizado</strong>.
                </div>
            </div>

            <!-- Contenedor de Alertas Dinámicas -->
            <div id="alerta-global" style="display: none;"></div>

            <!-- SECCIÓN 1: EVENTOS FINALIZADOS (ELEGIBLES) -->
            <h4 class="fw-bold text-dark mt-4 mb-3">
                <i class="fas fa-calendar-check text-success me-2"></i>Eventos Concluidos (Listos para solicitar)
            </h4>

            <?php if (empty($eventos_finalizados)): ?>
                <div class="p-4 bg-light text-center rounded mb-4">
                    <i class="fas fa-calendar-times fa-3x text-muted mb-2"></i>
                    <p class="text-muted mb-0">Aún no tienes participación en eventos que hayan finalizado.</p>
                </div>
            <?php else: ?>
                <?php foreach ($eventos_finalizados as $ev): ?>
                    <div class="evento-card" id="card-evento-<?php echo $ev['id_evento']; ?>">
                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                            <div style="max-width: 70%;">
                                <h5 class="fw-bold text-primary mb-1">
                                    <i class="fas fa-trophy text-warning me-1"></i><?php echo htmlspecialchars($ev['titulo']); ?>
                                </h5>
                                <p class="text-muted small mb-2">
                                    <i class="fas fa-calendar-alt me-1"></i>Fecha del evento: <strong><?php echo date('d/m/Y', strtotime($ev['fecha'])); ?></strong>
                                </p>
                                <div>
                                    <small class="text-muted d-block mb-1"><strong>Tus trabajos en este evento:</strong></small>
                                    <?php foreach ($ev['trabajos'] as $trabajo): ?>
                                        <span class="trabajo-tag" title="Estado: <?php echo ucfirst($trabajo['estado']); ?>">
                                            <i class="fas fa-file-alt me-1 text-primary"></i><?php echo htmlspecialchars($trabajo['titulo']); ?>
                                            <span class="badge bg-secondary ms-1"><?php echo ucfirst($trabajo['tipo_trabajo']); ?></span>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="text-end d-flex flex-column align-items-end justify-content-center" id="accion-evento-<?php echo $ev['id_evento']; ?>">
                                <?php if ($ev['solicitud_constancia']): ?>
                                    <?php $estado_sol = $ev['solicitud_constancia']['estado']; ?>
                                    <?php if ($estado_sol === 'pendiente'): ?>
                                        <span class="badge bg-warning text-dark badge-status">
                                            <i class="fas fa-clock me-1"></i>Solicitud enviada (En revisión)
                                        </span>
                                        <small class="text-muted mt-1">Solicitado el <?php echo date('d/m/Y', strtotime($ev['solicitud_constancia']['fecha_solicitud'])); ?></small>
                                    <?php elseif ($estado_sol === 'aprobada'): ?>
                                        <span class="badge bg-success badge-status">
                                            <i class="fas fa-check-circle me-1"></i>Constancia Aprobada
                                        </span>
                                        <small class="text-success mt-1">Revisa tu correo electrónico</small>
                                    <?php elseif ($estado_sol === 'rechazada'): ?>
                                        <span class="badge bg-danger badge-status mb-2">
                                            <i class="fas fa-times-circle me-1"></i>Solicitud Rechazada
                                        </span>
                                        <?php if (!empty($ev['solicitud_constancia']['observaciones'])): ?>
                                            <small class="text-danger d-block mb-2">Motivo: "<?php echo htmlspecialchars($ev['solicitud_constancia']['observaciones']); ?>"</small>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-sm btn-solicitar" onclick="solicitarConstancia(<?php echo $ev['id_evento']; ?>, this)">
                                            <i class="fas fa-redo me-1"></i> Volver a Solicitar
                                        </button>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <button type="button" class="btn btn-solicitar" onclick="solicitarConstancia(<?php echo $ev['id_evento']; ?>, this)">
                                        <i class="fas fa-certificate me-1"></i> Solicitar Constancia
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <!-- SECCIÓN 2: EVENTOS EN CURSO O PRÓXIMOS -->
            <?php if (!empty($eventos_en_curso)): ?>
                <h4 class="fw-bold text-dark mt-5 mb-3">
                    <i class="fas fa-hourglass-half text-warning me-2"></i>Eventos en Curso o Próximos
                </h4>
                <?php foreach ($eventos_en_curso as $ev): ?>
                    <div class="evento-card bg-light border-dashed">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div>
                                <h5 class="fw-bold text-secondary mb-1"><?php echo htmlspecialchars($ev['titulo']); ?></h5>
                                <p class="text-muted small mb-2">
                                    <i class="fas fa-calendar-alt me-1"></i>Fecha programada: <strong><?php echo date('d/m/Y', strtotime($ev['fecha'])); ?></strong>
                                </p>
                                <div>
                                    <small class="text-muted d-block mb-1">Trabajos registrados:</small>
                                    <?php foreach ($ev['trabajos'] as $trabajo): ?>
                                        <span class="trabajo-tag">
                                            <i class="fas fa-file-alt me-1"></i><?php echo htmlspecialchars($trabajo['titulo']); ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="text-end">
                                <span class="badge bg-secondary badge-status">
                                    <i class="fas fa-lock me-1"></i>Disponible al finalizar (<?php echo date('d/m/Y', strtotime($ev['fecha'])); ?>)
                                </span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <!-- Si no tiene trabajos en absoluto -->
            <?php if (empty($eventos_finalizados) && empty($eventos_en_curso)): ?>
                <div class="p-5 text-center bg-light rounded">
                    <i class="fas fa-file-signature fa-4x text-muted mb-3"></i>
                    <h5 class="fw-bold text-dark">No tienes trabajos registrados</h5>
                    <p class="text-muted mb-4">Para poder generar tu constancia de participación, primero debes registrar y presentar un trabajo académico en alguno de nuestros eventos.</p>
                    <a href="../registrar_trabajos.php" class="btn btn-solicitar">
                        <i class="fas fa-upload me-1"></i> Registrar un Trabajo
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        async function solicitarConstancia(idEvento, btnElement) {
            if (!confirm('¿Deseas enviar la solicitud de constancia para este evento? El sistema utilizará automáticamente tus datos de participante registrado.')) {
                return;
            }

            const originalHtml = btnElement.innerHTML;
            btnElement.disabled = true;
            btnElement.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Procesando...';

            try {
                const formData = new FormData();
                formData.append('id_evento', idEvento);

                const response = await fetch('solicitar_constancia.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();
                const alertaDiv = document.getElementById('alerta-global');

                alertaDiv.style.display = 'block';
                if (data.success) {
                    alertaDiv.className = 'alert alert-success alert-dismissible fade show';
                    alertaDiv.innerHTML = `<i class="fas fa-check-circle me-2"></i>${data.message}<button type="button" class="btn-close" data-bs-dismiss="alert"></button>`;
                    
                    // Actualizar el contenedor del botón a estado pendiente
                    const contenedorAccion = document.getElementById('accion-evento-' + idEvento);
                    if (contenedorAccion) {
                        contenedorAccion.innerHTML = `
                            <span class="badge bg-warning text-dark badge-status">
                                <i class="fas fa-clock me-1"></i>Solicitud enviada (En revisión)
                            </span>
                            <small class="text-muted mt-1">Solicitado justo ahora</small>
                        `;
                    }
                } else {
                    alertaDiv.className = 'alert alert-danger alert-dismissible fade show';
                    alertaDiv.innerHTML = `<i class="fas fa-exclamation-circle me-2"></i>${data.message}<button type="button" class="btn-close" data-bs-dismiss="alert"></button>`;
                    btnElement.disabled = false;
                    btnElement.innerHTML = originalHtml;
                }

                // Scroll suave a la alerta
                alertaDiv.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

            } catch (error) {
                console.error('Error:', error);
                alert('Error de comunicación con el servidor. Intenta de nuevo.');
                btnElement.disabled = false;
                btnElement.innerHTML = originalHtml;
            }
        }
    </script>
</body>
</html>