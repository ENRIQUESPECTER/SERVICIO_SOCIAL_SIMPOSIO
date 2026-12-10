<?php
session_start();
require "../includes/conexion.php";

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $usuario = trim($_POST['usuario']);
    $password = trim($_POST['password']);

    $sql = "SELECT * FROM administrador WHERE usuario = ? LIMIT 1";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("s", $usuario);
    $stmt->execute();
    $resultado = $stmt->get_result();

    try {
        if (empty($correo) || empty($password) || empty($tipo)) {
            $error = 'Por favor complete todos los campos obligatorios';
        }
        if($resultado->num_rows == 1){

            $admin = $resultado->fetch_assoc();

            if(password_verify($password, $admin['password'])){

                $_SESSION['admin_login'] = true;
                $_SESSION['id_admin'] = $admin['id_admin'];
                $_SESSION['usuario'] = $admin['usuario'];

                header("Location: index.php");
                exit();

            } else {
                $error = "Contraseña incorrecta";
            }
        }
        else{
            $error = 'Correo electrónico o Contraseña incorrectos';
        }
    } catch (PDOException $e) {
        $error = 'Error al iniciar sesión: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Proyecto Seguridad</title>
    <link rel="stylesheet" href="../Css/redunistyle.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../Js/funciones.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-EVSTQN3/azprG1Anm3QDgpJLIm9Nao0Yz1ztcQTwFspd3yD65VohhpuuCOmLASjC" crossorigin="anonymous">
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.8.1/css/all.css" integrity="sha384-50oBUHEmvpQ+1lW4y57PTFmhCaXp0ML5d60M1M7uH2+nqUivzIebhndOJK28anvf" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body {
            height: 100vh;
            background: linear-gradient(135deg, #0a7eeb, #c0902a);
        }
        .login-btn {
            width: 100%;
            padding: 14px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            background: linear-gradient(135deg, #0a7eeb, #c0902a);
            color: white;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-top: 10px;   
        }
        .login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(10, 126, 235, 0.4);
        }
        .campus-bar {
            text-align: center;
            color: white;
            font-size: 28px;
            font-weight: bold;
            margin-top: 79px;
            margin-bottom: 20px;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
        }
        .container {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: calc(100vh - 200px);
            padding: 20px;
        }
        .login-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 40px;
            max-width: 400px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
            backdrop-filter: blur(10px);
            animation: fadeInUp 0.6s ease-out;
        }
        .input-group {
            margin-bottom: 20px;
        }
        
        .input-group label {
            display: block;
            margin-bottom: 5px;
            color: #333;
            font-weight: 600;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .input-group input,
        .input-group select {
            width: 100%;
            padding: 10px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        
        .input-group input:focus,
        .input-group select:focus {
            outline: none;
            border-color: #0a7eeb;
            box-shadow: 0 0 0 3px rgba(10, 126, 235, 0.1);
        }
        .input-group select:hover,
        .input-group input:hover {
            border-color: #c0902a;
        }
        .menu .nav-link:hover {
            color: #ffd700 !important;
            transform: translateY(-2px);
        }
        /* Animación de entrada */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .login-card {
            animation: fadeInUp 0.6s ease-out;
        }
        
        /* Iconos decorativos (opcional) */
        .input-group {
            position: relative;
        }
        
        .input-group i {
            position: absolute;
            right: 15px;
            top: 36px;
            color: #999;
        }
    </style>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body>
    <nav class="navbar navbar-expand-lg border-bottom fixed-top" id="mainNav">
        <div class="navbar-brand container-fluid">
            <button class="navbar-toggler navbar-toggler-right navbar-dark" type="button" data-bs-toggle="collapse" data-bs-target=".navbar-collapse" aria-controls="navbarSupportedContent"
            aria-expanded="false" aria-label="Toggle Navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="navbar-collapse collapse" id="navbarResponsive">
                <ul class="navbar-nav nav nav-container menu">
                    <li class="nav-item"><a class="nav-link" href="index.php">Panel admin</a></li>
                    <li class="nav-item"><a class="nav-link" href="#">Convocatoria</a></li>
                    <li class="nav-item"><a class="nav-link" href="#">Ponencias</a></li>
                    <li class="nav-item"><a class="nav-link" href="../programa/index_programa.php">Eventos</a></li>
                </ul>
            </div>
        </div>
    </nav>
    <div class="campus-bar">
        FES CUAUTITLÁN
    </div>

    <div class="container-login justify-content-center">
        <div class="login-card">
            <?php if($error): ?>
                <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <form method="post">
                <div class="input-group">
                    <label for="correo">Usuario</label>
                    <input type="text" name="usuario" id="usuario" required placeholder="Nombre de Usuario">
                    <i class="bi bi-person-fill"></i>
                </div>
                <div class="input-group">
                    <label for="password">Contraseña</label>
                    <input type="password" name="password" id="password" required placeholder="Contraseña">
                    <i class="bi bi-lock-fill"></i>
                </div>
                <button type="submit" class="login-btn">Iniciar Sesión</button>
                <button type="button" class="login-btn"><a href="registro.html" style="text-decoration: none; color: rgb(0, 221, 255);">Registrarse</a></button>
            </form>
        </div>
    </div>
</body>
</html>
