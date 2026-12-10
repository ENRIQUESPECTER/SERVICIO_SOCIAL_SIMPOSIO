<?php
require("../includes/conexion.php");
require("../includes/auth.php");
include("header_programa.php");

if(!isset($_GET['id'])){
    die("Evento no especificado.");
}

$id_evento = intval($_GET['id']);


/* OBTENER EVENTO */
$stmt_evento = $conexion->prepare("
    SELECT * FROM evento
    WHERE id_evento = ?
");
$stmt_evento->bind_param("i", $id_evento);
$stmt_evento->execute();
$result_evento = $stmt_evento->get_result();

if($result_evento->num_rows == 0){
    die("Evento no encontrado.");
}

$evento = $result_evento->fetch_assoc();

/* OBTENER ACTIVIDADES */
$stmt_act = $conexion->prepare("
    SELECT a.*, t.nombre as tipo
    FROM actividad_evento a
    JOIN tipo_actividad t ON a.id_tipo = t.id_tipo
    WHERE a.id_evento = ? AND a.visible = 1
    ORDER BY a.hora_inicio ASC
");

$stmt_act->bind_param("i", $id_evento);
$stmt_act->execute();
$result_act = $stmt_act->get_result();

$actividades = [];

while($fila = $result_act->fetch_assoc()){
    $actividades[] = $fila;
}

/* CONFIGURAR HORARIOS */
$hora_actual = strtotime($evento['hora_inicio']);
$hora_fin_evento = strtotime($evento['hora_fin']);
?>
<div class="contenedor" style="margin-top: 130px;">
    <h1><?php echo htmlspecialchars($evento['titulo']); ?></h1>

        <p>
            <strong>Fecha:</strong>
            <?php echo date("d/m/Y", strtotime($evento['fecha'])); ?>
        </p>

        <div class="agenda-container">

        <?php while($hora_actual < $hora_fin_evento): ?>

    <?php
    $bloque_inicio = date("H:i", $hora_actual);
    $actividad_actual = null;

    foreach($actividades as $act){

        if($bloque_inicio == substr($act['hora_inicio'],0,5)){
            $actividad_actual = $act;
            break;
        }

    }

    ?>

    <?php if($actividad_actual): ?>

    <?php
    $hora_inicio_act = strtotime($actividad_actual['hora_inicio']);
    $hora_fin_act = strtotime($actividad_actual['hora_fin']);

    $duracion = ($hora_fin_act - $hora_inicio_act) / 60;
    ?>

    <div class="bloque-horario bloque-ocupado">

        <div>
            <strong>
            <?php echo date("H:i",$hora_inicio_act)." - ".date("H:i",$hora_fin_act); ?>
            </strong>
        </div>

        <div>
            <?php echo $actividad_actual['titulo']; ?>
            (<?php echo $actividad_actual['tipo']; ?>)
        </div>

    </div>

    <?php
    $hora_actual = $hora_fin_act;
    ?>

    <?php else: ?>

    <?php
    $bloque_fin = date("H:i", strtotime("+30 minutes", $hora_actual));
    ?>

    <div class="bloque-horario bloque-disponible">

        <div>
            <strong><?php echo $bloque_inicio." - ".$bloque_fin; ?></strong>
        </div>
        <?php if(esta_logeado()): ?>
        <div>
            Disponible

            <?php if(isset($_SESSION['tipo_usuario']) && $_SESSION['tipo_usuario']=="docente" || $_SESSION['tipo_usuario']=="alumno"): ?>

            <br><br>

            <a class="btn-registrar"
            href="../registrar_trabajos.php?id_evento=<?php echo $id_evento; ?>&fecha=<?php echo $evento['fecha']; ?>
            &hora_inicio=<?php echo $bloque_inicio; ?>&hora_fin=<?php echo $bloque_fin; ?>">
                Registrar actividad
            </a>

            <?php endif; ?>

        </div>
        <?php endif; ?>
    </div>

    <?php
    $hora_actual = strtotime("+30 minutes", $hora_actual);
    ?>

    <?php endif; ?>

    <?php endwhile; ?>

        </div>

        <a href="index_programa.php" class="btn-volver">← Volver</a>

    </div>

    </body>
</html>