<?php

session_start();

if (!isset($_SESSION['usuario']) || ($_SESSION['rol'] ?? '') !== 'cliente') {
    header('Location: inicioS.html');
    exit;
}

require_once 'conexion.php';

$idcliente = (int)$_SESSION['idcliente'];

$stmt = $conexion->prepare("SELECT nombre, apellidos FROM clientes WHERE idcliente = ?");
$stmt->bind_param("i", $idcliente);
$stmt->execute();

$cliente = $stmt->get_result()->fetch_assoc();

$nombre = $cliente['nombre'] ?? $_SESSION['usuario'];
$apellidos = $cliente['apellidos'] ?? '';

?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Mi espacio | Patitas</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">

    <link rel="stylesheet" href="estilo.css">
<style>
.enlace-navegacion{position:relative;z-index:5;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;pointer-events:auto;}
.card-cute a{position:relative;z-index:5;display:inline-block;padding:8px 12px;border-radius:18px;}
.card-cute a:hover{background:#fff0f6;}
.card-catalogo-links{display:flex;flex-direction:column;gap:9px;margin-top:14px;}
.card-catalogo-links a{display:block;padding:10px 12px;border-radius:14px;background:#fff3f8;color:#c34f83;text-decoration:none;font-weight:600;}
.card-catalogo-links a:hover{background:#ffe5ef;}
.hero .btn-pink,.hero .btn-lightpink{position:relative;z-index:5;cursor:pointer;pointer-events:auto;}
</style>
</head>

<body>

    <nav class="navbar">

        <a class="navbar-brand" href="index.html">
            <img src="pink.jpg" alt="">
            Patitas ♡
        </a>

        <a class="nav-link" href="cerrarSesion.php">
            Cerrar sesión
        </a>

    </nav>


    <main class="page-wrap">

        <section class="hero">

            <div>

                <span class="eyebrow">Mi espacio de cliente</span>

                <h1>
                    ¡Hola, <?php echo htmlspecialchars($nombre); ?>! 🐾
                </h1>

                <p>
                    Qué alegría tenerte en Veterinaria Patitas.
                    Aquí puedes consultar nuestros productos y seguir explorando nuestro sitio.
                </p>

                <a class="btn-pink enlace-navegacion" href="./productos.php" onclick="window.location.assign(this.href); return false;">Ver productos</a>
                <a class="btn-lightpink enlace-navegacion" href="./agendarCita.php" onclick="window.location.assign(this.href); return false;">Agendar una cita</a>

            </div>

            <img src="cute.webp" alt="Mascotitas">

        </section>


        <div class="cards">

            <article class="card-cute">

                <div class="card-icon">🛍️</div>

                <h3>Productos</h3>

                <p>
                    Explora nuestros productos de baño y cuidado, además de los medicamentos disponibles para tu mascota.
                </p>

                <div class="card-catalogo-links">
                    <a class="enlace-navegacion" href="./productos.php#bano">🧴 Productos de baño y cuidado →</a>
                    <a class="enlace-navegacion" href="./productos.php#medicamentos">💊 Medicamentos →</a>
                    <a class="enlace-navegacion" href="./productos.php">Ver todos los productos →</a>
                </div>

            </article>


            <article class="card-cute">
                <div class="card-icon">✂️</div>
                <h3>Estilista para mascotas</h3>
                <p>Agenda baño, corte de pelo y arreglo de tu mascota con nuestro servicio de estética.</p>
                <a class="enlace-navegacion" href="./agendarCita.php#formulario-cita" onclick="window.location.assign(this.href); return false;">Agendar estética →</a>
            </article>

            <article class="card-cute">
                <div class="card-icon">📋</div>
                <h3>Mis atenciones</h3>
                <p>Consulta e imprime los diagnósticos, tratamientos, servicios, costos y recomendaciones enviados por el personal.</p>
                <a class="enlace-navegacion" href="./mis_atenciones.php">Ver mis atenciones →</a>
            </article>

            <article class="card-cute">
                <div class="card-icon">🩺</div>
                <h3>Agendar cita</h3>
                <p>Solicita una consulta, vacunación o servicio para tu mascota.</p>
                <a class="enlace-navegacion" href="./agendarCita.php" onclick="window.location.assign(this.href); return false;">Agendar ahora →</a>
            </article>


        </div>

    </main>


    <footer class="footer">

        Gracias por confiar en nosotros,

        <?php echo htmlspecialchars(trim($nombre . ' ' . $apellidos)); ?>

        ♡

    </footer>

</body>
</html>