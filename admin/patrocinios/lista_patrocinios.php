<?php
session_start();
require_once '../../includes/conexion.php';
require_once '../../includes/auth.php';
require_once '../../includes/funciones.php';
require_once '../../includes/notificaciones.php';

if (!es_admin()) {
    header('Location: ../login_admin.php');
    exit;
}

$mensaje = $_SESSION['mensaje_patrocinio'] ?? '';
$tipo_mensaje = $_SESSION['tipo_mensaje_patrocinio'] ?? '';
unset($_SESSION['mensaje_patrocinio'], $_SESSION['tipo_mensaje_patrocinio']);

// Obtener todas las solicitudes de patrocinio con datos detallados
$sql = "
    SELECT 
        p.id_patrocinio,
        p.id_articulo,
        p.id_empresa,
        p.fecha_solicitud,
        p.estado,
        p.comentarios_empresa,
        p.comentarios_autor as observaciones_admin,
        p.fecha_respuesta,
        a.titulo as proyecto_titulo,
        a.tipo_trabajo,
        a.categoria as proyecto_categoria,
        e.nombre_empresa,
        e.sector as empresa_sector,
        u_emp.nombre as rep_nombre,
        u_emp.apellidos as rep_apellidos,
        u_emp.correo as empresa_correo,
        u_autor.nombre as autor_nombre,
        u_autor.apellidos as autor_apellidos,
        u_autor.correo as autor_correo,
        u_autor.tipo_usuario as autor_tipo
    FROM patrocinios p
    JOIN articulo a ON p.id_articulo = a.id_articulo
    JOIN empresa e ON p.id_empresa = e.id_empresa
    JOIN usuario u_emp ON e.id_usuario = u_emp.id_usuario
    LEFT JOIN usuario u_autor ON (
        u_autor.id_usuario = (
            SELECT COALESCE(
                (SELECT al.id_usuario FROM articulo_alumno aa JOIN alumno al ON aa.id_alumno = al.id_alumno WHERE aa.id_articulo = a.id_articulo AND aa.rol = 'autor' LIMIT 1),
                (SELECT doc.id_usuario FROM articulo_docente ad JOIN docente doc ON ad.id_docente = doc.id_docente WHERE ad.id_articulo = a.id_articulo LIMIT 1),
                a.id_usuario
            )
        )
    )
    ORDER BY 
        CASE WHEN p.estado = 'pendiente' THEN 0 ELSE 1 END,
        p.fecha_solicitud DESC
";
$result = $conexion->query($sql);
$solicitudes = [];
$stats = ['total' => 0, 'pendientes' => 0, 'aceptados' => 0, 'rechazados' => 0];

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $solicitudes[] = $row;
        $stats['total']++;
        if ($row['estado'] == 'pendiente') $stats['pendientes']++;
        elseif ($row['estado'] == 'aceptado') $stats['aceptados']++;
        elseif ($row['estado'] == 'rechazado') $stats['rechazados']++;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Patrocinios - Admin</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.8.1/css/all.css">
    <!-- DataTables -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css">
    <!-- Tu CSS personalizado -->
    <link rel="stylesheet" href="../../Css/admin.css">
    <style>
        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin-top: 6rem;
            min-height: 100vh;
        }
        #mainNav {
            background-color: #293e6b !important;
            padding: 10px 0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .navbar-brand { 
            color: white !important; 
            font-weight: bold;
            font-size: 1.5rem;
        }
        .nav-link { 
            color: white !important;
            font-weight: 500;
        }
        .card-custom {
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            border: none;
            background: white;
            margin-bottom: 25px;
        }
        .stat-badge {
            font-size: 1.1rem;
            padding: 8px 15px;
            border-radius: 30px;
            font-weight: 600;
        }
        .badge-pendiente { background-color: #ffc107; color: #212529; }
        .badge-aceptado { background-color: #198754; color: white; }
        .badge-rechazado { background-color: #dc3545; color: white; }
        .btn-action {
            border-radius: 20px;
            padding: 5px 12px;
            font-size: 0.85rem;
            font-weight: 500;
            margin-right: 4px;
            margin-bottom: 4px;
        }
        .acciones-td {
            min-width: 170px;
            white-space: nowrap;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark fixed-top" id="mainNav">
        <div class="container-fluid">
            <a class="navbar-brand" href="../index.php">
                <i class="fas fa-calculator me-2"></i>SIMPOSIO FESC C4
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item"><a class="nav-link" href="../index.php"><i class="fas fa-home me-1"></i>Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link" href="../eventos/lista_eventos.php"><i class="fas fa-scroll me-1"></i>Lista Eventos</a></li>
                    <li class="nav-item"><a class="nav-link" href="../actividades/lista_actividades.php"><i class="fas fa-chalkboard me-1"></i>Agenda Actividades</a></li>
                    <li class="nav-item"><a class="nav-link" href="../trabajos/pendientes.php"><i class="fas fa-calendar me-1"></i>Evaluación de Trabajos</a></li>
                    <li class="nav-item"><a class="nav-link active" href="lista_patrocinios.php"><i class="fas fa-hand-holding-usd me-1"></i>Evaluar Patrocinios</a></li>
                    <li class="nav-item"><a class="nav-link" href="../../constancia_simposio/admin_constancias.php"><i class="fas fa-certificate me-1"></i>Solicitudes Constancias</a></li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                            <i class="fas fa-user-circle me-1"></i> <?php echo htmlspecialchars($_SESSION['usuario'] ?? 'Admin'); ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Cerrar sesión</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid px-4">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="fw-bold text-dark mb-0">
                    <i class="fas fa-hand-holding-usd me-2 text-primary"></i>Autorización y Gestión de Patrocinios
                </h2>
                <p class="text-muted mb-0">Revisa, aprueba, rechaza o libera las solicitudes de empresas interesadas en patrocinar proyectos académicos.</p>
            </div>
            <a href="../index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-1"></i> Volver al Dashboard
            </a>
        </div>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo htmlspecialchars($tipo_mensaje); ?> alert-dismissible fade show" role="alert">
                <i class="fas fa-info-circle me-2"></i><?php echo htmlspecialchars($mensaje); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Tarjetas de Estadísticas -->
        <div class="row mb-4">
            <div class="col-md-3 col-sm-6 mb-3">
                <div class="card card-custom p-3 bg-white border-start border-primary border-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="text-muted fw-bold text-uppercase small">Total Solicitudes</span>
                            <h3 class="mb-0 fw-bold"><?php echo $stats['total']; ?></h3>
                        </div>
                        <i class="fas fa-handshake fa-2x text-primary opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-3">
                <div class="card card-custom p-3 bg-white border-start border-warning border-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="text-muted fw-bold text-uppercase small">Pendientes</span>
                            <h3 class="mb-0 fw-bold text-warning"><?php echo $stats['pendientes']; ?></h3>
                        </div>
                        <i class="fas fa-clock fa-2x text-warning opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-3">
                <div class="card card-custom p-3 bg-white border-start border-success border-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="text-muted fw-bold text-uppercase small">Aprobados</span>
                            <h3 class="mb-0 fw-bold text-success"><?php echo $stats['aceptados']; ?></h3>
                        </div>
                        <i class="fas fa-check-circle fa-2x text-success opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-3">
                <div class="card card-custom p-3 bg-white border-start border-danger border-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="text-muted fw-bold text-uppercase small">Rechazados</span>
                            <h3 class="mb-0 fw-bold text-danger"><?php echo $stats['rechazados']; ?></h3>
                        </div>
                        <i class="fas fa-times-circle fa-2x text-danger opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabla principal -->
        <div class="card card-custom p-4">
            <div class="table-responsive">
                <table id="tabla-patrocinios" class="table table-hover table-striped">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Proyecto / Trabajo</th>
                            <th>Empresa Solicitante</th>
                            <th>Autor del Trabajo</th>
                            <th>Fecha Solicitud</th>
                            <th>Mensaje Empresa</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($solicitudes as $index => $s): ?>
                            <tr>
                                <td class="fw-bold"><?php echo $s['id_patrocinio']; ?></td>
                                <td>
                                    <div class="fw-bold text-primary"><?php echo htmlspecialchars($s['proyecto_titulo']); ?></div>
                                    <small class="text-muted">
                                        <span class="badge bg-secondary"><?php echo ucfirst(htmlspecialchars($s['tipo_trabajo'])); ?></span>
                                        <?php echo htmlspecialchars($s['proyecto_categoria']); ?>
                                    </small>
                                </td>
                                <td>
                                    <div class="fw-bold"><i class="fas fa-building text-warning me-1"></i><?php echo htmlspecialchars($s['nombre_empresa']); ?></div>
                                    <small class="text-muted">
                                        Sector: <?php echo htmlspecialchars($s['empresa_sector'] ?? 'General'); ?><br>
                                        <i class="fas fa-envelope me-1"></i><?php echo htmlspecialchars($s['empresa_correo']); ?>
                                    </small>
                                </td>
                                <td>
                                    <div>
                                        <i class="fas fa-user-tag text-info me-1"></i>
                                        <?php echo htmlspecialchars(($s['autor_nombre'] ?? 'Sin autor') . ' ' . ($s['autor_apellidos'] ?? '')); ?>
                                    </div>
                                    <small class="text-muted">
                                        Rol: <?php echo ucfirst(htmlspecialchars($s['autor_tipo'] ?? 'Usuario')); ?><br>
                                        <?php echo htmlspecialchars($s['autor_correo'] ?? ''); ?>
                                    </small>
                                </td>
                                <td>
                                    <small><?php echo date('d/m/Y H:i', strtotime($s['fecha_solicitud'])); ?></small>
                                </td>
                                <td>
                                    <?php if (!empty($s['comentarios_empresa'])): ?>
                                        <span class="d-inline-block text-truncate" style="max-width: 180px;" title="<?php echo htmlspecialchars($s['comentarios_empresa']); ?>">
                                            "<?php echo htmlspecialchars($s['comentarios_empresa']); ?>"
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small"><em>Sin mensaje</em></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($s['estado'] == 'pendiente'): ?>
                                        <span class="badge badge-pendiente"><i class="fas fa-clock me-1"></i>Pendiente</span>
                                    <?php elseif ($s['estado'] == 'aceptado'): ?>
                                        <span class="badge badge-aceptado"><i class="fas fa-check-circle me-1"></i>Aprobado</span>
                                    <?php else: ?>
                                        <span class="badge badge-rechazado"><i class="fas fa-times-circle me-1"></i>Rechazado</span>
                                    <?php endif; ?>
                                </td>
                                <td class="acciones-td">
                                    <?php if ($s['estado'] == 'pendiente'): ?>
                                        <button type="button" class="btn btn-sm btn-success btn-action" 
                                                onclick="abrirModalAprobar(<?php echo $s['id_patrocinio']; ?>, '<?php echo htmlspecialchars(addslashes($s['nombre_empresa'])); ?>', '<?php echo htmlspecialchars(addslashes($s['proyecto_titulo'])); ?>')">
                                            <i class="fas fa-check"></i> Aprobar
                                        </button>
                                        <button type="button" class="btn btn-sm btn-danger btn-action" 
                                                onclick="abrirModalRechazar(<?php echo $s['id_patrocinio']; ?>, '<?php echo htmlspecialchars(addslashes($s['nombre_empresa'])); ?>', '<?php echo htmlspecialchars(addslashes($s['proyecto_titulo'])); ?>')">
                                            <i class="fas fa-times"></i> Rechazar
                                        </button>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-sm btn-info text-white btn-action" 
                                                onclick="verDetallesPatrocinio(<?php echo htmlspecialchars(json_encode($s)); ?>)">
                                            <i class="fas fa-eye"></i> Detalles
                                        </button>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger btn-action" 
                                            onclick="abrirModalEliminar(<?php echo $s['id_patrocinio']; ?>, '<?php echo htmlspecialchars(addslashes($s['nombre_empresa'])); ?>', '<?php echo htmlspecialchars(addslashes($s['proyecto_titulo'])); ?>')"
                                            title="Liberar / Eliminar este registro de la tabla">
                                        <i class="fas fa-trash-alt"></i> Liberar
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Aprobar Patrocinio -->
    <div class="modal fade" id="modalAprobar" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form action="procesar_patrocinio.php" method="POST">
                    <input type="hidden" name="id_patrocinio" id="aprobar_id">
                    <input type="hidden" name="accion" value="aceptar">
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title"><i class="fas fa-check-circle me-2"></i>Aprobar Solicitud de Patrocinio</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p>¿Estás seguro de que deseas <strong>APROBAR</strong> el patrocinio de la empresa <strong id="aprobar_empresa"></strong> para el proyecto <strong id="aprobar_proyecto"></strong>?</p>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Observaciones o nota administrativa (Opcional):</label>
                            <textarea name="comentarios_admin" class="form-control" rows="3" placeholder="Mensaje visible para la empresa y el autor..."></textarea>
                        </div>
                        <div class="alert alert-success small mb-0">
                            <i class="fas fa-info-circle me-1"></i> Se notificará inmediatamente tanto a la empresa patrocinadora como al autor del trabajo.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-success"><i class="fas fa-check me-1"></i> Confirmar Aprobación</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Rechazar Patrocinio -->
    <div class="modal fade" id="modalRechazar" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form action="procesar_patrocinio.php" method="POST">
                    <input type="hidden" name="id_patrocinio" id="rechazar_id">
                    <input type="hidden" name="accion" value="rechazar">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title"><i class="fas fa-times-circle me-2"></i>Rechazar Solicitud de Patrocinio</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p>¿Estás seguro de que deseas <strong>RECHAZAR</strong> el patrocinio de la empresa <strong id="rechazar_empresa"></strong> para el proyecto <strong id="rechazar_proyecto"></strong>?</p>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Motivo del rechazo (Opcional):</label>
                            <textarea name="comentarios_admin" class="form-control" rows="3" placeholder="Indica a la empresa el motivo del rechazo..."></textarea>
                        </div>
                        <div class="alert alert-warning small mb-0">
                            <i class="fas fa-exclamation-triangle me-1"></i> Se enviará una notificación a la empresa informando la decisión.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-danger"><i class="fas fa-times me-1"></i> Confirmar Rechazo</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Liberar / Eliminar Patrocinio -->
    <div class="modal fade" id="modalEliminar" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form action="procesar_patrocinio.php" method="POST">
                    <input type="hidden" name="id_patrocinio" id="eliminar_id">
                    <input type="hidden" name="accion" value="eliminar">
                    <div class="modal-header bg-dark text-white">
                        <h5 class="modal-title"><i class="fas fa-trash-alt me-2"></i>Liberar / Eliminar Registro de Patrocinio</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p>¿Deseas <strong>ELIMINAR</strong> el registro de solicitud de patrocinio #<span id="eliminar_id_label" class="fw-bold"></span>?</p>
                        <ul class="text-muted small">
                            <li>Empresa: <strong id="eliminar_empresa"></strong></li>
                            <li>Proyecto: <strong id="eliminar_proyecto"></strong></li>
                        </ul>
                        <div class="alert alert-warning small mb-0">
                            <i class="fas fa-exclamation-triangle me-1"></i> Esta acción liberará el registro para evitar la acumulación excesiva de filas en la tabla.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-danger"><i class="fas fa-trash-alt me-1"></i> Sí, Liberar Registro</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Ver Detalles -->
    <div class="modal fade" id="modalDetalles" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-info-circle me-2"></i>Detalles del Patrocinio</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="detalles_contenido">
                    <!-- Contenido dinámico -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
    <script>
        $(document).ready(function() {
            $('#tabla-patrocinios').DataTable({
                language: { url: '//cdn.datatables.net/plug-ins/1.11.5/i18n/es-ES.json' },
                order: [[0, 'desc']],
                pageLength: 10
            });
        });

        function abrirModalAprobar(id, empresa, proyecto) {
            document.getElementById('aprobar_id').value = id;
            document.getElementById('aprobar_empresa').textContent = empresa;
            document.getElementById('aprobar_proyecto').textContent = proyecto;
            new bootstrap.Modal(document.getElementById('modalAprobar')).show();
        }

        function abrirModalRechazar(id, empresa, proyecto) {
            document.getElementById('rechazar_id').value = id;
            document.getElementById('rechazar_empresa').textContent = empresa;
            document.getElementById('rechazar_proyecto').textContent = proyecto;
            new bootstrap.Modal(document.getElementById('modalRechazar')).show();
        }

        function abrirModalEliminar(id, empresa, proyecto) {
            document.getElementById('eliminar_id').value = id;
            document.getElementById('eliminar_id_label').textContent = id;
            document.getElementById('eliminar_empresa').textContent = empresa;
            document.getElementById('eliminar_proyecto').textContent = proyecto;
            new bootstrap.Modal(document.getElementById('modalEliminar')).show();
        }

        function verDetallesPatrocinio(data) {
            const estadoBadge = data.estado === 'aceptado' 
                ? '<span class="badge bg-success">Aprobado</span>' 
                : (data.estado === 'rechazado' ? '<span class="badge bg-danger">Rechazado</span>' : '<span class="badge bg-warning text-dark">Pendiente</span>');

            let html = `
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="p-3 bg-light rounded">
                            <h6 class="fw-bold text-primary mb-2"><i class="fas fa-file-alt me-1"></i> Información del Proyecto</h6>
                            <p class="mb-1"><strong>Título:</strong> ${data.proyecto_titulo}</p>
                            <p class="mb-1"><strong>Categoría:</strong> ${data.proyecto_categoria}</p>
                            <p class="mb-0"><strong>Tipo:</strong> ${data.tipo_trabajo}</p>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="p-3 bg-light rounded">
                            <h6 class="fw-bold text-warning mb-2"><i class="fas fa-building me-1"></i> Empresa Solicitante</h6>
                            <p class="mb-1"><strong>Empresa:</strong> ${data.nombre_empresa}</p>
                            <p class="mb-1"><strong>Contacto:</strong> ${data.rep_nombre || ''} ${data.rep_apellidos || ''}</p>
                            <p class="mb-0"><strong>Email:</strong> <a href="mailto:${data.empresa_correo}">${data.empresa_correo}</a></p>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="p-3 bg-light rounded">
                            <h6 class="fw-bold text-info mb-2"><i class="fas fa-user me-1"></i> Autor del Trabajo</h6>
                            <p class="mb-1"><strong>Nombre:</strong> ${data.autor_nombre || ''} ${data.autor_apellidos || ''}</p>
                            <p class="mb-1"><strong>Tipo de usuario:</strong> ${data.autor_tipo || 'Usuario'}</p>
                            <p class="mb-0"><strong>Email:</strong> ${data.autor_correo || 'No disponible'}</p>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="p-3 bg-light rounded">
                            <h6 class="fw-bold text-secondary mb-2"><i class="fas fa-info-circle me-1"></i> Estado y Fechas</h6>
                            <p class="mb-1"><strong>Estado actual:</strong> ${estadoBadge}</p>
                            <p class="mb-1"><strong>Fecha de solicitud:</strong> ${data.fecha_solicitud}</p>
                            <p class="mb-0"><strong>Fecha de resolución:</strong> ${data.fecha_respuesta || 'Pendiente'}</p>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="p-3 border rounded">
                            <h6 class="fw-bold mb-1"><i class="fas fa-comment me-1"></i> Mensaje enviado por la Empresa:</h6>
                            <p class="mb-0 text-muted fst-italic">"${data.comentarios_empresa || 'Sin mensaje adicional'}"</p>
                        </div>
                    </div>
                    ${data.observaciones_admin ? `
                    <div class="col-12">
                        <div class="p-3 border-start border-4 border-info bg-light rounded">
                            <h6 class="fw-bold mb-1"><i class="fas fa-clipboard-check me-1"></i> Observaciones de la Administración:</h6>
                            <p class="mb-0">"${data.observaciones_admin}"</p>
                        </div>
                    </div>` : ''}
                </div>
            `;
            document.getElementById('detalles_contenido').innerHTML = html;
            new bootstrap.Modal(document.getElementById('modalDetalles')).show();
        }
    </script>
</body>
</html>
