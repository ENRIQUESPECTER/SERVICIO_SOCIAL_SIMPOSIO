<?php
session_start();
require "../includes/conexion.php";
if(!isset($_SESSION['admin_login'])){
    header("Location: ../admin/login_admin.php");
    exit();
} 
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Solicitudes de Constancias - Admin</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.8.1/css/all.css">
    <!-- DataTables -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css">
    <!-- Tu CSS personalizado -->
    <link rel="stylesheet" href="../Css/admin.css">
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
        .badge-pendiente { background-color: #ffc107; color: #212529; font-weight: 600; padding: 6px 12px; border-radius: 20px; }
        .badge-aprobada { background-color: #198754; color: white; font-weight: 600; padding: 6px 12px; border-radius: 20px; }
        .badge-rechazada { background-color: #dc3545; color: white; font-weight: 600; padding: 6px 12px; border-radius: 20px; }
        .btn-action {
            border-radius: 20px;
            padding: 4px 12px;
            font-size: 0.85rem;
            font-weight: 500;
            margin-right: 4px;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark fixed-top" id="mainNav">
        <div class="container-fluid">
            <a class="navbar-brand" href="../admin/index.php">
                <i class="fas fa-calculator me-2"></i>SIMPOSIO FESC C4
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item"><a class="nav-link" href="../admin/index.php"><i class="fas fa-home me-1"></i>Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link" href="../admin/eventos/lista_eventos.php"><i class="fas fa-scroll me-1"></i>Lista Eventos</a></li>
                    <li class="nav-item"><a class="nav-link" href="../admin/actividades/lista_actividades.php"><i class="fas fa-chalkboard me-1"></i>Agenda Actividades</a></li>
                    <li class="nav-item"><a class="nav-link" href="../admin/trabajos/pendientes.php"><i class="fas fa-calendar me-1"></i>Evaluación de Trabajos</a></li>
                    <li class="nav-item"><a class="nav-link" href="../admin/patrocinios/lista_patrocinios.php"><i class="fas fa-hand-holding-usd me-1"></i>Evaluar Patrocinios</a></li>
                    <li class="nav-item"><a class="nav-link active" href="admin_constancias.php"><i class="fas fa-certificate me-1"></i>Solicitudes Constancias</a></li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                            <i class="fas fa-user-circle me-1"></i> <?php echo htmlspecialchars($_SESSION['usuario'] ?? 'Admin'); ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="../admin/logout.php"><i class="fas fa-sign-out-alt me-2"></i>Cerrar sesión</a></li>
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
                    <i class="fas fa-certificate me-2 text-primary"></i>Gestión de Solicitudes de Constancias
                </h2>
                <p class="text-muted mb-0">Revisa las solicitudes de constancia emitidas automáticamente por los participantes y genera su constancia digital.</p>
            </div>
            <a href="../admin/index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-1"></i> Volver al Dashboard
            </a>
        </div>

        <div id="alerta-mensaje"></div>

        <!-- Tarjetas de Estadísticas -->
        <div class="row mb-4">
            <div class="col-md-4 col-sm-6 mb-3">
                <div class="card card-custom p-3 bg-white border-start border-warning border-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="text-muted fw-bold text-uppercase small">Pendientes de Aprobación</span>
                            <h3 class="mb-0 fw-bold text-warning" id="stat-pendientes">0</h3>
                        </div>
                        <i class="fas fa-clock fa-2x text-warning opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-4 col-sm-6 mb-3">
                <div class="card card-custom p-3 bg-white border-start border-success border-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="text-muted fw-bold text-uppercase small">Constancias Aprobadas</span>
                            <h3 class="mb-0 fw-bold text-success" id="stat-aprobadas">0</h3>
                        </div>
                        <i class="fas fa-check-circle fa-2x text-success opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-4 col-sm-6 mb-3">
                <div class="card card-custom p-3 bg-white border-start border-danger border-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="text-muted fw-bold text-uppercase small">Constancias Rechazadas</span>
                            <h3 class="mb-0 fw-bold text-danger" id="stat-rechazadas">0</h3>
                        </div>
                        <i class="fas fa-times-circle fa-2x text-danger opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabla principal -->
        <div class="card card-custom p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold text-primary mb-0"><i class="fas fa-list me-2"></i>Listado de Solicitudes</h5>
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="cargarSolicitudes()">
                    <i class="fas fa-sync-alt me-1"></i> Actualizar
                </button>
            </div>
            <div class="table-responsive">
                <table id="tabla-constancias" class="table table-hover table-striped align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>#</th>
                            <th>Participante</th>
                            <th>Correo Electrónico</th>
                            <th>Evento / Conferencia</th>
                            <th>Fecha Participación</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="tabla-body">
                        <tr>
                            <td colspan="7" class="text-center py-4">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Cargando...</span>
                                </div>
                                <p class="text-muted mt-2 mb-0">Cargando solicitudes...</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Rechazar Solicitud -->
    <div class="modal fade" id="modalRechazo" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="fas fa-times-circle me-2"></i>Rechazar Solicitud de Constancia</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="rechazar_id">
                    <p>Indica el motivo por el cual se rechaza la solicitud de constancia para <strong id="rechazar_nombre"></strong>:</p>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Motivo del rechazo *</label>
                        <textarea id="rechazar_motivo" class="form-control" rows="3" placeholder="Ej: No se localizó registro de asistencia física en la sesión..." required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-danger" onclick="confirmarRechazo()"><i class="fas fa-times me-1"></i> Confirmar Rechazo</button>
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
        let dataTableInstance = null;

        async function cargarSolicitudes() {
            try {
                const response = await fetch('crud_constancias.php?action=read_todas');
                if (!response.ok) throw new Error(`HTTP ${response.status}`);
                const data = await response.json();

                if (dataTableInstance) {
                    dataTableInstance.destroy();
                }

                const tbody = document.getElementById('tabla-body');
                if (!data.success || !data.solicitudes || data.solicitudes.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">No se encontraron solicitudes registradas.</td></tr>';
                    document.getElementById('stat-pendientes').textContent = '0';
                    document.getElementById('stat-aprobadas').textContent = '0';
                    document.getElementById('stat-rechazadas').textContent = '0';
                    return;
                }

                let pendientes = 0, aprobadas = 0, rechazadas = 0;
                let html = '';

                data.solicitudes.forEach(s => {
                    const estado = s.estado ? s.estado.toLowerCase() : 'pendiente';
                    let badge = '';
                    let acciones = '';

                    if (estado === 'pendiente') {
                        pendientes++;
                        badge = '<span class="badge badge-pendiente"><i class="fas fa-clock me-1"></i>Pendiente</span>';
                        acciones = `
                            <button type="button" class="btn btn-sm btn-success btn-action" onclick="aprobar(${s.id}, '${escapeHtml(addslashes(s.nombre_completo))}')">
                                <i class="fas fa-check me-1"></i>Aprobar
                            </button>
                            <button type="button" class="btn btn-sm btn-danger btn-action" onclick="abrirModalRechazo(${s.id}, '${escapeHtml(addslashes(s.nombre_completo))}')">
                                <i class="fas fa-times me-1"></i>Rechazar
                            </button>
                        `;
                    } else if (estado === 'aprobada') {
                        aprobadas++;
                        badge = '<span class="badge badge-aprobada"><i class="fas fa-check-circle me-1"></i>Aprobada</span>';
                        acciones = '<small class="text-success"><i class="fas fa-check-double me-1"></i>Constancia emitida</small>';
                    } else if (estado === 'rechazada') {
                        rechazadas++;
                        badge = '<span class="badge badge-rechazada"><i class="fas fa-times-circle me-1"></i>Rechazada</span>';
                        acciones = `<small class="text-danger" title="${escapeHtml(s.observaciones || '')}">Motivo: ${escapeHtml(s.observaciones || 'Sin motivo')}</small>`;
                    }

                    html += `<tr>
                        <td class="fw-bold">${s.id}</td>
                        <td>
                            <div class="fw-bold text-dark"><i class="fas fa-user-graduate text-primary me-1"></i>${escapeHtml(s.nombre_completo)}</div>
                            <small class="text-muted">Rol: ${escapeHtml(s.rol || 'Ponente')}</small>
                        </td>
                        <td><a href="mailto:${escapeHtml(s.email)}">${escapeHtml(s.email)}</a></td>
                        <td>
                            <div class="fw-bold text-primary">${escapeHtml(s.nombre_conferencia || 'Simposio')}</div>
                        </td>
                        <td><small>${s.fecha_participacion || '-'}</small></td>
                        <td>${badge}</td>
                        <td>${acciones}</td>
                    </tr>`;
                });

                tbody.innerHTML = html;
                document.getElementById('stat-pendientes').textContent = pendientes;
                document.getElementById('stat-aprobadas').textContent = aprobadas;
                document.getElementById('stat-rechazadas').textContent = rechazadas;

                dataTableInstance = $('#tabla-constancias').DataTable({
                    language: { url: '//cdn.datatables.net/plug-ins/1.11.5/i18n/es-ES.json' },
                    order: [[0, 'desc']],
                    pageLength: 10
                });

            } catch (error) {
                mostrarMensaje('Error al cargar solicitudes: ' + error.message, 'danger');
            }
        }

        async function aprobar(id, nombre) {
            if (!confirm(`¿Estás seguro de APROBAR la solicitud de constancia para ${nombre}? Se generará la constancia oficial.`)) return;
            mostrarMensaje('Procesando constancia...', 'info');

            try {
                const fd = new FormData();
                fd.append('action', 'aprobar_y_enviar');
                fd.append('id', id);

                const response = await fetch('procesar_constancia_completo.php', { method: 'POST', body: fd });
                const text = await response.text();
                let data;
                try {
                    data = JSON.parse(text);
                } catch(e) {
                    throw new Error('Respuesta del servidor no válida: ' + text.substring(0, 150));
                }

                mostrarMensaje(data.message, data.success ? 'success' : 'danger');
                if (data.success) cargarSolicitudes();
            } catch (error) {
                mostrarMensaje('Error en la petición: ' + error.message, 'danger');
            }
        }

        function abrirModalRechazo(id, nombre) {
            document.getElementById('rechazar_id').value = id;
            document.getElementById('rechazar_nombre').textContent = nombre;
            document.getElementById('rechazar_motivo').value = '';
            new bootstrap.Modal(document.getElementById('modalRechazo')).show();
        }

        async function confirmarRechazo() {
            const id = document.getElementById('rechazar_id').value;
            const motivo = document.getElementById('rechazar_motivo').value.trim();

            if (!motivo) {
                alert('Por favor ingresa un motivo para el rechazo.');
                return;
            }

            const modalEl = document.getElementById('modalRechazo');
            bootstrap.Modal.getInstance(modalEl).hide();
            mostrarMensaje('Procesando rechazo...', 'info');

            try {
                const fd = new FormData();
                fd.append('action', 'rechazar');
                fd.append('id', id);
                fd.append('motivo', motivo);

                const response = await fetch('procesar_constancia_completo.php', { method: 'POST', body: fd });
                const text = await response.text();
                let data = JSON.parse(text);

                mostrarMensaje(data.message, data.success ? 'success' : 'danger');
                if (data.success) cargarSolicitudes();
            } catch (error) {
                mostrarMensaje('Error al rechazar: ' + error.message, 'danger');
            }
        }

        function mostrarMensaje(msg, tipo) {
            const div = document.getElementById('alerta-mensaje');
            div.innerHTML = `
                <div class="alert alert-${tipo} alert-dismissible fade show" role="alert">
                    <i class="fas ${tipo === 'success' ? 'fa-check-circle' : 'fa-info-circle'} me-2"></i>${msg}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            `;
            setTimeout(() => {
                if (div.querySelector('.alert')) {
                    div.innerHTML = '';
                }
            }, 6000);
        }

        function escapeHtml(str) {
            if (!str) return '';
            return str.replace(/[&<>]/g, function(m) {
                if (m === '&') return '&amp;';
                if (m === '<') return '&lt;';
                if (m === '>') return '&gt;';
                return m;
            });
        }

        function addslashes(str) {
            if (!str) return '';
            return str.replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/"/g, '\\"');
        }

        document.addEventListener('DOMContentLoaded', cargarSolicitudes);
    </script>
</body>
</html>