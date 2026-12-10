<?php
session_start();
require_once '../../includes/conexion.php';
require_once '../../includes/auth.php';
require_once '../../includes/funciones.php';

if (!es_admin()) {
    header('Location: ../login_admin.php');
    exit;
}

// Obtener trabajos con PDF (pendientes o aprobados)
$trabajos = obtener_trabajos_con_pdf($conexion, null); // todos los que tienen PDF
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Evaluar extensos con IA - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.8.1/css/all.css">
    <link rel="stylesheet" href="../../Css/admin.css">
    <style>
        /* admin.css */
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin-top: 6rem;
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
        .nav-tabs {
            border-bottom: 2px solid #dee2e6;
            margin-bottom: 20px;
        }

        .nav-tabs .nav-link {
            color: #495057;
            font-weight: 600;
            border: none;
            padding: 10px 20px;
            margin-right: 5px;
            border-radius: 10px 10px 0 0;
            background: #e9ecef;
        }

        .nav-tabs .nav-link:hover {
            color: #293e6b;
            background: #dee2e6;
        }

        .nav-tabs .nav-link.active {
            color: #293e6b;
            background: white;
            border: 2px solid #dee2e6;
            border-bottom-color: white;
            transform: translateY(2px);
        }

        .admin-navbar {
            background: linear-gradient(135deg, #293e6b, #1a2b4a);
            padding: 1rem 0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .admin-navbar .logo {
            color: white;
            font-size: 1.5rem;
            font-weight: bold;
        }

        .admin-navbar .nav-links a {
            color: white;
            margin: 0 1rem;
            text-decoration: none;
            transition: 0.3s;
        }

        .admin-navbar .nav-links a:hover {
            color: #D59F0F;
        }

        .dashboard {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            padding: 2rem;
        }

        .card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            transition: transform 0.3s;
        }

        .card:hover {
            transform: translateY(-5px);
        }

        .card h2 {
            font-size: 2.5rem;
            margin: 0;
            color: #293e6b;
        }

        .card p {
            margin: 0.5rem 0 1rem;
            color: #6c757d;
        }

        .btn-primary {
            background: #293e6b;
            border: none;
            border-radius: 30px;
            padding: 0.5rem 1rem;
            transition: 0.3s;
        }
        .btn-primary:hover {
            background: #D59F0F;
            transform: translateY(-2px);
        }

        .btn-success, .btn-danger, .btn-info {
            border-radius: 20px;
            padding: 0.3rem 0.8rem;
            font-size: 0.8rem;
        }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark fixed-top" id="mainNav" style="background-color: #293e6b;">
    <div class="container-fluid">
        <a class="navbar-brand" href="../index.php">
            <i class="fas fa-calculator me-2"></i>ADMIN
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
                <li class="nav-item"><a class="nav-link" href="../patrocinios/lista_patrocinios.php"><i class="fas fa-hand-holding-usd me-1"></i>Evaluar Patrocinios</a></li>
                <li class="nav-item"><a class="nav-link" href="../../constancia_simposio/admin_constancias.php"><i class="fas fa-certificate me-1"></i>Solicitudes Constancias</a></li>
                <li class="nav-item"><a class="nav-link" href="../trabajos/evaluacion.php"><i class="fas fa-calendar me-1"></i>Evaluación Extensos</a></li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                            <i class="fas fa-user-circle me-1"></i> <?php echo $_SESSION['usuario'];  ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Cerrar sesión</a></li>
                        </ul>
                    </li>
            </ul>
        </div>
    </div>
</nav>
    <div class="container mt-5">
        <h2><i class="fas fa-robot me-2"></i>Evaluación de extensos</h2>
        <p>Si asi lo desea, se puede utilizar inteligencia artificial para analizar los PDF subidos y determinar si cumplen los requisitos.</p>

        <?php if ($trabajos->num_rows == 0): ?>
            <div class="alert alert-info">No hay trabajos con archivo PDF subido.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-bordered table-hover">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Título</th>
                            <th>Autor</th>
                            <th>Tipo</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $trabajos->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo $row['id_articulo']; ?></td>
                            <td><?php echo htmlspecialchars($row['titulo']); ?></td>
                            <td><?php echo htmlspecialchars($row['autor_nombre'] . ' ' . $row['autor_apellidos']); ?></td>
                            <td><?php echo ucfirst($row['tipo_trabajo']); ?></td>
                            <td>
                                <span class="badge bg-<?php echo $row['estado'] == 'aprobado' ? 'success' : ($row['estado'] == 'rechazado' ? 'danger' : 'warning'); ?>">
                                    <?php echo ucfirst($row['estado']); ?>
                                </span>
                             </td>
                            <td>
                                <a href="evaluar.php?id=<?php echo $row['id_articulo']; ?>" class="btn btn-primary btn-sm">
                                    <i class="fas fa-brain"></i> Evaluar con IA
                                </a>
                             </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>