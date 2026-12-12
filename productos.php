<?php
session_start();
require_once 'conexion.php';

$mensaje = "";
$tipoMensaje = "";

// Permisos de venta separados por puesto.
$rolActual = strtolower(trim((string)($_SESSION['rol'] ?? '')));
$puestoActual = mb_strtolower(trim((string)($_SESSION['puesto'] ?? '')), 'UTF-8');
$esAdminCatalogo = ($rolActual === 'administrador');
$esVeterinario = ($rolActual === 'empleado' && $puestoActual === 'veterinario');
$esEstilista = ($rolActual === 'empleado' && in_array($puestoActual, ['estilista', 'estilista para mascotas'], true));
$esRecepcionista = ($rolActual === 'empleado' && $puestoActual === 'recepcionista');
// Veterinario y estilista no venden artículos del catálogo general.
$puedeVender = ($rolActual === 'cliente' || $rolActual === 'administrador' || $esRecepcionista);
// Compatibilidad con instalaciones anteriores: relacionar cada venta con su artículo.
$colVentaArticulo = $conexion->query("SHOW COLUMNS FROM ventas LIKE 'idarticulo'");
if ($colVentaArticulo && $colVentaArticulo->num_rows === 0) {
    $conexion->query("ALTER TABLE ventas ADD COLUMN idarticulo INT UNSIGNED NULL AFTER idventa");
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['comprar'])) {
    if (!$puedeVender) { http_response_code(403); exit("Tu cuenta no tiene permiso para registrar ventas."); }

    $idarticulo = filter_var($_POST['idarticulo'] ?? null, FILTER_VALIDATE_INT);
    $cantidad = filter_var($_POST['cantidad'] ?? null, FILTER_VALIDATE_INT);
    $clienteNombre = trim($_POST['cliente_nombre'] ?? '');
    $clienteTelefono = trim($_POST['cliente_telefono'] ?? '');
    $clienteCorreo = trim($_POST['cliente_correo'] ?? '');
    $clienteDireccion = trim($_POST['cliente_direccion'] ?? '');
    $metodoPago = trim($_POST['metodo_pago'] ?? '');
    $metodosPermitidos = ['Efectivo al recibir', 'Transferencia bancaria'];

    if (!$idarticulo || !$cantidad || $cantidad < 1 || $clienteNombre === '' ||
        $clienteTelefono === '' || !filter_var($clienteCorreo, FILTER_VALIDATE_EMAIL) ||
        $clienteDireccion === '' || !in_array($metodoPago, $metodosPermitidos, true)) {
        $mensaje = "Completa correctamente todos los datos de la compra.";
        $tipoMensaje = "danger";
    } else {
        try {
            $conexion->begin_transaction();
            $consulta = $conexion->prepare(
                "SELECT titulo, precio, stock FROM articulos WHERE idarticulo = ? FOR UPDATE"
            );
            $consulta->bind_param("i", $idarticulo);
            $consulta->execute();
            $productoCompra = $consulta->get_result()->fetch_assoc();

            if (!$productoCompra) throw new Exception("El producto seleccionado ya no existe.");
            if ((int)$productoCompra['stock'] < $cantidad) {
                throw new Exception("No hay suficientes existencias. Disponibles: " . (int)$productoCompra['stock']);
            }

            $titulo = $productoCompra['titulo'];
            $precio = (float)$productoCompra['precio'];
            $total = round($precio * $cantidad, 2);

            $actualizar = $conexion->prepare(
                "UPDATE articulos SET stock = stock - ? WHERE idarticulo = ? AND stock >= ?"
            );
            $actualizar->bind_param("iii", $cantidad, $idarticulo, $cantidad);
            $actualizar->execute();
            if ($actualizar->affected_rows !== 1) throw new Exception("No fue posible actualizar el inventario.");

            $venta = $conexion->prepare(
                "INSERT INTO ventas
                (idarticulo, producto, cantidad, precio_unitario, total, cliente_nombre, cliente_telefono,
                 cliente_correo, cliente_direccion, metodo_pago)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $venta->bind_param(
                "isiddsssss", $idarticulo, $titulo, $cantidad, $precio, $total, $clienteNombre,
                $clienteTelefono, $clienteCorreo, $clienteDireccion, $metodoPago
            );
            $venta->execute();
            $folio = $venta->insert_id;
            $conexion->commit();

            $mensaje = "¡Compra registrada correctamente! Folio #" . $folio .
                       ". Total: $" . number_format($total, 2);
            $tipoMensaje = "success";
        } catch (Throwable $e) {
            try { $conexion->rollback(); } catch (Throwable $ignorado) {}
            error_log("Error al registrar compra: " . $e->getMessage());
            $mensaje = "No se pudo registrar la compra. Verifica que la tabla ventas tenga todos los campos actualizados.";
            $tipoMensaje = "danger";
        }
    }
}

// Asegurar que los inventarios existan incluso si el cliente abre primero el catálogo.
$conexion->query("CREATE TABLE IF NOT EXISTS inventario_bano (
 idproducto INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(120) NOT NULL,
 marca VARCHAR(100) NULL, tipo VARCHAR(80) NOT NULL, descripcion TEXT NULL,
 foto_producto VARCHAR(255) NULL, existencia DECIMAL(10,2) NOT NULL DEFAULT 0,
 costo_unitario DECIMAL(10,2) NOT NULL DEFAULT 0, unidad VARCHAR(30) NOT NULL DEFAULT 'piezas',
 existencia_minima DECIMAL(10,2) NOT NULL DEFAULT 1, fecha_caducidad DATE NULL,
 actualizado TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$fotoBano = $conexion->query("SHOW COLUMNS FROM inventario_bano LIKE 'foto_producto'");
if ($fotoBano && $fotoBano->num_rows === 0) $conexion->query("ALTER TABLE inventario_bano ADD foto_producto VARCHAR(255) NULL AFTER descripcion");
$conexion->query("CREATE TABLE IF NOT EXISTS inventario_medicamentos (
 idmedicamento INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(140) NOT NULL,
 marca VARCHAR(100) NULL, presentacion VARCHAR(100) NOT NULL, descripcion TEXT NULL,
 existencia DECIMAL(10,2) NOT NULL DEFAULT 0, costo_unitario DECIMAL(10,2) NOT NULL DEFAULT 0,
 unidad VARCHAR(30) NOT NULL DEFAULT 'piezas', existencia_minima DECIMAL(10,2) NOT NULL DEFAULT 1,
 fecha_caducidad DATE NULL, imagen_url VARCHAR(600) NULL,
 actualizado TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$imgMed = $conexion->query("SHOW COLUMNS FROM inventario_medicamentos LIKE 'imagen_url'");
if ($imgMed && $imgMed->num_rows === 0) $conexion->query("ALTER TABLE inventario_medicamentos ADD imagen_url VARCHAR(600) NULL");

// El administrador puede eliminar artículos directamente desde las tarjetas del catálogo.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['accion'] ?? '', ['admin_eliminar_bano', 'admin_eliminar_medicamento'], true)) {
    if ($rolActual !== 'administrador') { http_response_code(403); exit('Solo el administrador puede eliminar productos.'); }
    $accionEliminar = $_POST['accion'];
    $idEliminar = filter_var($_POST['idarticulo'] ?? null, FILTER_VALIDATE_INT);
    if (!$idEliminar || $idEliminar < 1) {
        $mensaje = 'No se identificó el producto que deseas eliminar.'; $tipoMensaje = 'danger';
    } else {
        if ($accionEliminar === 'admin_eliminar_bano') {
            $del = $conexion->prepare('DELETE FROM inventario_bano WHERE idproducto = ?');
        } else {
            $del = $conexion->prepare('DELETE FROM inventario_medicamentos WHERE idmedicamento = ?');
        }
        $del->bind_param('i', $idEliminar);
        if ($del->execute() && $del->affected_rows > 0) {
            $ancla = $accionEliminar === 'admin_eliminar_bano' ? '#bano' : '#medicamentos';
            header('Location: productos.php' . $ancla); exit;
        }
        $mensaje = 'No se pudo eliminar el producto. Puede que ya no exista o esté relacionado con otro registro.'; $tipoMensaje = 'danger';
    }
}

// Compatibilidad con bases de datos que ya tenían la tabla de ventas de inventario.
foreach (['cliente_correo' => 'VARCHAR(150) NULL AFTER cliente_telefono',
          'cliente_direccion' => 'VARCHAR(255) NULL AFTER cliente_correo'] as $col => $definition) {
    $check = $conexion->query("SHOW COLUMNS FROM ventas_inventario LIKE '$col'");
    if ($check && $check->num_rows === 0) {
        $conexion->query("ALTER TABLE ventas_inventario ADD COLUMN $col $definition");
    }
}

// Compra de artículos provenientes de los inventarios de baño y medicamentos.
$conexion->query("CREATE TABLE IF NOT EXISTS ventas_inventario (
 idventa INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tipo_inventario ENUM('bano','medicamento') NOT NULL,
 idarticulo INT UNSIGNED NULL,
 nombre_articulo VARCHAR(160) NOT NULL,
 cantidad DECIMAL(10,2) NOT NULL,
 precio_unitario DECIMAL(10,2) NOT NULL,
 total DECIMAL(10,2) NOT NULL,
 cliente_nombre VARCHAR(150) NOT NULL,
 cliente_telefono VARCHAR(40) NULL,
 cliente_correo VARCHAR(150) NULL,
 cliente_direccion VARCHAR(255) NULL,
 metodo_pago VARCHAR(60) NOT NULL,
 vendido_por VARCHAR(100) NOT NULL,
 fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_venta_inv_fecha(fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'comprar_inventario') {
    if (($rolActual ?? '') !== 'cliente') { http_response_code(403); exit('Esta compra desde el catálogo está disponible para clientes.'); }
    $tipoInv = $_POST['tipo_inventario'] ?? '';
    $idInv = filter_var($_POST['idarticulo'] ?? null, FILTER_VALIDATE_INT);
    $cantInv = filter_var($_POST['cantidad'] ?? null, FILTER_VALIDATE_FLOAT);
    $nombreCli = trim($_POST['cliente_nombre'] ?? '');
    $telCli = trim($_POST['cliente_telefono'] ?? '');
    $correoCli = trim($_POST['cliente_correo'] ?? '');
    $direccionCli = trim($_POST['cliente_direccion'] ?? '');
    $pagoInv = trim($_POST['metodo_pago'] ?? '');
    if (!in_array($tipoInv, ['bano','medicamento'], true) || !$idInv || !$cantInv || $cantInv <= 0 ||
        $nombreCli === '' || $telCli === '' || !filter_var($correoCli, FILTER_VALIDATE_EMAIL) ||
        $direccionCli === '' || !in_array($pagoInv, ['Efectivo al recibir','Transferencia bancaria'], true)) {
        $mensaje = 'Completa correctamente los datos de la compra.'; $tipoMensaje = 'danger';
    } else {
        try {
            $conexion->begin_transaction();
            if ($tipoInv === 'bano') {
                $q = $conexion->prepare('SELECT nombre, existencia, costo_unitario, unidad FROM inventario_bano WHERE idproducto=? FOR UPDATE');
            } else {
                $q = $conexion->prepare('SELECT nombre, presentacion, existencia, costo_unitario, unidad FROM inventario_medicamentos WHERE idmedicamento=? FOR UPDATE');
            }
            $q->bind_param('i', $idInv); $q->execute(); $artInv = $q->get_result()->fetch_assoc();
            if (!$artInv) throw new Exception('El producto ya no está disponible.');
            if ((float)$artInv['existencia'] < $cantInv) throw new Exception('No hay existencias suficientes.');
            if ($tipoInv === 'bano') {
                $u = $conexion->prepare('UPDATE inventario_bano SET existencia=existencia-? WHERE idproducto=? AND existencia>=?');
            } else {
                $u = $conexion->prepare('UPDATE inventario_medicamentos SET existencia=existencia-? WHERE idmedicamento=? AND existencia>=?');
            }
            $u->bind_param('did', $cantInv, $idInv, $cantInv); $u->execute();
            if ($u->affected_rows !== 1) throw new Exception('No se pudo actualizar el inventario.');
            $nombreArt = $artInv['nombre'];
            if ($tipoInv === 'medicamento' && !empty($artInv['presentacion'])) $nombreArt .= ' · '.$artInv['presentacion'];
            $precioInv = (float)$artInv['costo_unitario']; $totalInv = round($precioInv * $cantInv, 2);
            $vendedor = (string)($_SESSION['usuario'] ?? $nombreCli);
            $ins = $conexion->prepare('INSERT INTO ventas_inventario(tipo_inventario,idarticulo,nombre_articulo,cantidad,precio_unitario,total,cliente_nombre,cliente_telefono,cliente_correo,cliente_direccion,metodo_pago,vendido_por) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
            $ins->bind_param('sisiddssssss', $tipoInv, $idInv, $nombreArt, $cantInv, $precioInv, $totalInv, $nombreCli, $telCli, $correoCli, $direccionCli, $pagoInv, $vendedor);
            $ins->execute(); $folioInv = $ins->insert_id; $conexion->commit();
            $mensaje = '¡Compra registrada! Folio #'.$folioInv.' · Total: $'.number_format($totalInv,2); $tipoMensaje = 'success';
        } catch (Throwable $e) {
            try { $conexion->rollback(); } catch (Throwable $ignorado) {}
            error_log('Error compra inventario catálogo: '.$e->getMessage());
            $mensaje = 'No se pudo registrar la compra: '.$e->getMessage(); $tipoMensaje = 'danger';
        }
    }
}

// BUSCADORES: aceptan el nombre completo o una parte, además de marca, descripción y categoría.
$categoria = trim($_GET['categoria'] ?? '');
$buscarProducto = trim($_GET['buscar_producto'] ?? '');
$buscarBano = trim($_GET['buscar_bano'] ?? '');
$buscarMedicamento = trim($_GET['buscar_medicamento'] ?? '');

$sqlProductos = "SELECT idarticulo, titulo, descripcion, precio, stock, categoria, imagen
                 FROM articulos
                 WHERE (? = '' OR categoria COLLATE utf8mb4_general_ci LIKE CONCAT('%', ?, '%'))
                   AND (? = '' OR titulo COLLATE utf8mb4_general_ci LIKE CONCAT('%', ?, '%')
                              OR descripcion COLLATE utf8mb4_general_ci LIKE CONCAT('%', ?, '%')
                              OR categoria COLLATE utf8mb4_general_ci LIKE CONCAT('%', ?, '%'))
                 ORDER BY titulo";
$stmt = $conexion->prepare($sqlProductos);
$stmt->bind_param('ssssss', $categoria, $categoria, $buscarProducto, $buscarProducto, $buscarProducto, $buscarProducto);
$stmt->execute();
$resultado = $stmt->get_result();

$sqlBano = "SELECT idproducto,nombre,marca,tipo,descripcion,foto_producto,existencia,costo_unitario,unidad
            FROM inventario_bano
            WHERE ? = '' OR nombre COLLATE utf8mb4_general_ci LIKE CONCAT('%', ?, '%')
                         OR marca COLLATE utf8mb4_general_ci LIKE CONCAT('%', ?, '%')
                         OR tipo COLLATE utf8mb4_general_ci LIKE CONCAT('%', ?, '%')
                         OR descripcion COLLATE utf8mb4_general_ci LIKE CONCAT('%', ?, '%')
            ORDER BY nombre";
$stmtBano = $conexion->prepare($sqlBano);
$stmtBano->bind_param('sssss', $buscarBano, $buscarBano, $buscarBano, $buscarBano, $buscarBano);
$stmtBano->execute();
$productosBano = $stmtBano->get_result();

$sqlMedicamentos = "SELECT idmedicamento,nombre,marca,presentacion,descripcion,imagen_url,existencia,costo_unitario,unidad
                    FROM inventario_medicamentos
                    WHERE ? = '' OR nombre COLLATE utf8mb4_general_ci LIKE CONCAT('%', ?, '%')
                                 OR marca COLLATE utf8mb4_general_ci LIKE CONCAT('%', ?, '%')
                                 OR presentacion COLLATE utf8mb4_general_ci LIKE CONCAT('%', ?, '%')
                                 OR descripcion COLLATE utf8mb4_general_ci LIKE CONCAT('%', ?, '%')
                    ORDER BY nombre";
$stmtMedicamentos = $conexion->prepare($sqlMedicamentos);
$stmtMedicamentos->bind_param('sssss', $buscarMedicamento, $buscarMedicamento, $buscarMedicamento, $buscarMedicamento, $buscarMedicamento);
$stmtMedicamentos->execute();
$medicamentosCatalogo = $stmtMedicamentos->get_result();

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Productos | Patitas ♡</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css"
rel="stylesheet">

<link rel="stylesheet" href="estilo.css">

<style>

.cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
    gap: 25px;
    margin-top: 30px;
}

.card-cute {
    background: white;
    border-radius: 20px;
    padding: 20px;
    box-shadow: 0 5px 18px rgba(220, 120, 160, 0.15);
    text-align: center;
    /* Sin transformacion: evita que el modal fijo de compra parpadee o cambie de posicion. */
    transition: box-shadow 0.2s ease;
}

.card-cute:hover {
    transform: none;
    box-shadow: 0 7px 22px rgba(220, 120, 160, 0.20);
}

.imagen-producto {
    width: 100%;
    height: 180px;
    object-fit: contain;
    background: #fff5f9;
    border-radius: 15px;
    margin-bottom: 15px;
}

.card-cute h3 {
    color: #bd6689;
    font-size: 21px;
    font-weight: bold;
}

.card-cute p {
    color: #777;
}

.precio {
    color: #d45b8b;
    font-size: 23px;
    font-weight: bold;
}

.btn-comprar {
    background: #e889ad;
    color: white;
    border: none;
    border-radius: 12px;
    padding: 11px 20px;
    width: 100%;
    margin-top: 12px;
    font-weight: bold;
}

.btn-comprar:hover {
    background: #d76d98;
    color: white;
}

.cantidad {
    width: 75px;
    padding: 7px;
    border: 1px solid #efc4d5;
    border-radius: 10px;
    text-align: center;
}

.alerta-compra {
    border-radius: 15px;
    margin-bottom: 25px;
}

.stock {
    color: #a65d7d;
    font-size: 14px;
}


.modal-compra{display:none;position:fixed;inset:0;background:rgba(35,20,28,.58);z-index:99999;align-items:center;justify-content:center;padding:18px;opacity:0;visibility:hidden;}
.modal-compra.abierto{display:flex;opacity:1;visibility:visible;}
.contenido-modal{background:#fff;width:min(560px,100%);max-height:90vh;overflow-y:auto;border-radius:18px;padding:26px;position:relative;box-shadow:0 15px 45px rgba(0,0,0,.25);text-align:left;transform:none;animation:none;}
body.modal-compra-abierta{overflow:hidden;}
.contenido-modal h2{color:#bd6689;margin:0 35px 8px 0;}
.contenido-modal label{display:block;margin-top:9px;font-weight:600;color:#694653;}
.cerrar-modal{position:absolute;right:14px;top:8px;border:0;background:transparent;font-size:32px;color:#9a5873;cursor:pointer;}
</style>

</head>

<body>

<!-- MENÚ -->

<nav class="navbar navbar-expand-lg">

<div class="container-fluid">

<a class="navbar-brand" href="index.html">
<img src="pink.jpg" alt="Patitas">
Patitas ♡
</a>

<button class="navbar-toggler" type="button"
data-bs-toggle="collapse" data-bs-target="#menu">

<span class="navbar-toggler-icon"></span>

</button>

<div class="collapse navbar-collapse" id="menu">

<ul class="navbar-nav ms-auto">
<?php if(isset($_SESSION['rol']) && $_SESSION['rol']==='administrador'): ?>
<li class="nav-item"><a class="nav-link" href="Administrador.php">← Regresar al administrador</a></li>
<?php elseif(isset($_SESSION['rol']) && $_SESSION['rol']==='empleado'): ?>
<li class="nav-item"><a class="nav-link" href="Empleados.php">← Regresar</a></li>
<?php elseif(isset($_SESSION['rol']) && $_SESSION['rol']==='cliente'): ?>
<li class="nav-item"><a class="nav-link" href="Clientes.php">← Regresar</a></li>
<?php endif; ?>

<li class="nav-item">
<a class="nav-link" href="index.html">Inicio</a>
</li>

<li class="nav-item">
<a class="nav-link" href="productos.php">Productos</a>
</li>



</ul>

</div>
</div>
</nav>


<!-- CONTENIDO -->

<main class="page-wrap">

<?php if (isset($_GET['stock_actualizado'])): ?>
<div class="alert alert-success alerta-compra">Se agregaron existencias al producto correctamente.</div>
<?php elseif (isset($_GET['stock_error'])): ?>
<div class="alert alert-danger alerta-compra">No se pudo actualizar el inventario. Verifica la cantidad e inténtalo nuevamente.</div>
<?php endif; ?>

<h1 class="section-title">
Nuestro rinconcito de productos 🛍️
</h1>
<?php if ($esAdminCatalogo): ?><div class="alert alerta-compra" style="background:#fff0f6;border:1px solid #f1cbd9;color:#a94f76;border-radius:15px;padding:14px 18px"><strong>Modo administrador:</strong> aquí puedes revisar todos los productos, incluidos los agotados, y usar los botones para eliminar o vender artículos de baño y medicamentos.</div><?php endif; ?>

<p class="section-subtitle">
Encuentra todo lo que necesitas para consentir a tus compañeritos. ♡
</p>

<div class="catalogo-ilustrado">
  <div><strong>Todo para consentir a tu mascota</strong><p>Alimento, accesorios y productos para cuidar a tus compañeritos. ♡</p></div>
  <img src="cute.webp" alt="Ilustración de una veterinaria acompañada de mascotas">
</div>
<style>.catalogo-ilustrado{display:flex;align-items:center;justify-content:space-between;gap:20px;min-height:175px;margin:22px 0 28px;padding:18px 30px;border-radius:24px;background:linear-gradient(110deg,#ffe8f0,#fff7f1);overflow:hidden}.catalogo-ilustrado div{max-width:60%;color:#a94f76}.catalogo-ilustrado strong{font-size:clamp(1.25rem,2.5vw,1.8rem)}.catalogo-ilustrado p{margin:8px 0 0;color:#866575}.catalogo-ilustrado img{width:210px;max-height:165px;object-fit:contain;border-radius:16px}@media(max-width:600px){.catalogo-ilustrado{padding:16px}.catalogo-ilustrado img{width:115px}.catalogo-ilustrado div{max-width:70%}}</style>


<!-- MENSAJES -->

<?php if ($mensaje != ''): ?>

<div class="alert alert-<?php echo $tipoMensaje; ?> alerta-compra">

<?php echo htmlspecialchars($mensaje); ?>

</div>

<?php endif; ?>


<!-- FILTRO -->

<form class="panel mb-4" method="GET" style="display:flex;flex-wrap:wrap;align-items:end;gap:10px">
<div>
<label class="fw-bold" for="buscar_producto">Buscar producto por nombre:</label>
<input type="text" id="buscar_producto" name="buscar_producto" value="<?php echo htmlspecialchars($buscarProducto, ENT_QUOTES); ?>"
placeholder="Escribe el nombre completo o una parte..." style="max-width:320px;padding:10px;border:1px solid #f5d5e2;border-radius:12px">
</div>
<div>
<label class="fw-bold" for="categoria">Categoría (opcional):</label>
<input type="text" id="categoria" name="categoria" value="<?php echo htmlspecialchars($categoria, ENT_QUOTES); ?>"
placeholder="Ej. Alimento, juguetes..." style="max-width:220px;padding:10px;border:1px solid #f5d5e2;border-radius:12px">
</div>
<button class="btn-pink" type="submit">Buscar</button>
<a class="btn-lightpink" href="productos.php">Ver todos</a>
</form>


<!-- PRODUCTOS -->

<div class="cards">

<?php if ($resultado->num_rows > 0): ?>

<?php while ($producto = $resultado->fetch_assoc()): ?>

<article class="card-cute">

<img
class="imagen-producto"
src="<?php echo htmlspecialchars($producto['imagen']); ?>"
alt="<?php echo htmlspecialchars($producto['titulo']); ?>"
onerror="this.src='pink.jpg'"
>

<h3>
<?php echo htmlspecialchars($producto['titulo']); ?>
</h3>

<p>
<?php echo htmlspecialchars($producto['descripcion']); ?>
</p>

<span class="badge bg-danger-subtle text-danger">
<?php echo htmlspecialchars($producto['categoria']); ?>
</span>

<br><br>

<div class="precio">

$<?php echo number_format($producto['precio'], 2); ?>

</div>

<p class="stock">
<?php if ((int)$producto['stock'] > 0): ?>
    Disponibles: <?php echo (int)$producto['stock']; ?>
<?php else: ?>
    <span class="badge bg-secondary">Agotado</span>
<?php endif; ?>
</p>


<?php if (($_SESSION['rol'] ?? '') === 'administrador'): ?>
    <?php if ((int)$producto['stock'] === 0): ?>
    <form method="POST" action="actualizarStock.php" style="margin:10px 0 14px;text-align:left;background:#fff5f9;padding:12px;border-radius:12px">
        <input type="hidden" name="idarticulo" value="<?php echo (int)$producto['idarticulo']; ?>">
        <label style="display:block;font-weight:600;color:#9f5575;margin-bottom:6px">Agregar existencias (producto agotado):</label>
        <div style="display:flex;gap:8px;align-items:center">
            <input type="number" name="cantidad_agregar" min="1" max="100000" value="1" required style="width:90px;padding:8px;border:1px solid #efc4d5;border-radius:9px">
            <button type="submit" class="btn-comprar" style="margin:0">＋ Agregar stock</button>
        </div>
    </form>
    <?php endif; ?>
    <form method="POST" action="eliminarProducto.php" onsubmit="return confirm('¿Eliminar este producto del catálogo?');" style="margin-bottom:12px">
        <input type="hidden" name="idarticulo" value="<?php echo (int)$producto['idarticulo']; ?>">
        <button type="submit" class="btn-comprar" style="background:#bd5578">Eliminar producto</button>
    </form>
<?php endif; ?>

<!-- FORMULARIO DE COMPRA -->

<?php if ((int)$producto['stock'] > 0 && $puedeVender): ?>
<button type="button" class="btn-comprar" onclick="abrirCompra(this)"><?=($rolActual === 'cliente' ? '🛒 Comprar ahora' : '🛍️ Vender a cliente')?></button>
<div class="modal-compra" aria-hidden="true">
  <div class="contenido-modal" role="dialog" aria-modal="true" aria-label="Datos de compra">
    <button type="button" class="cerrar-modal" onclick="cerrarCompra(this)" aria-label="Cerrar">×</button>
    <h2><?=($rolActual === 'cliente' ? 'Finalizar compra' : 'Registrar venta a cliente')?></h2>
    <p><?=($rolActual === 'cliente' ? 'Completa tus datos para continuar con el pedido.' : 'Registra la venta para el cliente que estás atendiendo.')?></p>
    <form method="POST" action="productos.php">
      <input type="hidden" name="idarticulo" value="<?php echo (int)$producto['idarticulo']; ?>">
      <label for="cantidad_<?php echo (int)$producto['idarticulo']; ?>">Cantidad:</label>
      <input class="cantidad" type="number" name="cantidad" id="cantidad_<?php echo (int)$producto['idarticulo']; ?>" value="1" min="1" max="<?php echo (int)$producto['stock']; ?>" required>
      <label class="form-label">Datos del cliente – nombre completo:</label>
      <input class="form-control mb-2" type="text" name="cliente_nombre" maxlength="150" required placeholder="Nombre y apellidos">
      <label class="form-label">Datos del cliente – teléfono:</label>
      <input class="form-control mb-2" type="tel" name="cliente_telefono" maxlength="25" required placeholder="Teléfono de contacto">
      <label class="form-label">Datos del cliente – correo electrónico:</label>
      <input class="form-control mb-2" type="email" name="cliente_correo" maxlength="150" required placeholder="correo@ejemplo.com">
      <label class="form-label">Datos del cliente – dirección:</label>
      <textarea class="form-control mb-2" name="cliente_direccion" maxlength="255" rows="2" required placeholder="Calle, número, colonia, municipio y referencias"></textarea>
      <label class="form-label">Método de pago:</label>
      <select class="form-select mb-2" name="metodo_pago" required>
        <option value="">Selecciona cómo pagarás</option>
        <option value="Efectivo al recibir">Efectivo al recibir</option>
        <option value="Transferencia bancaria">Transferencia bancaria</option>
      </select>
      <small class="text-muted d-block mb-3">El pago con tarjeta en línea se habilitará al configurar las credenciales oficiales de Mercado Pago. No escribas datos de tarjeta en este sitio.</small>
      <button type="submit" name="comprar" class="btn-comprar"><?=($rolActual === 'cliente' ? 'Confirmar pedido' : 'Confirmar venta')?></button>
    </form>
  </div>
</div>
<?php else: ?>
<p class="text-muted fw-bold">Por el momento no hay existencias.</p>
<?php endif; ?>

</article>

<?php endwhile; ?>

<?php else: ?>

<div class="panel" style="grid-column:1/-1;text-align:center">

<h3>🌸 No hay productos disponibles</h3>

<p>Pronto tendremos más artículos para tus mascotas.</p>

</div>

<?php endif; ?>

</div>

<section class="mt-5" id="bano">
<h2 class="section-title">🧴 Baño y cuidado</h2>
<p class="section-subtitle">Productos de baño disponibles para comprar. ♡</p>
<form class="panel mb-4" method="GET" style="display:flex;flex-wrap:wrap;align-items:end;gap:10px">
  <label class="fw-bold" for="buscar_bano">Buscar producto de baño:</label>
  <input type="text" id="buscar_bano" name="buscar_bano" value="<?=htmlspecialchars($buscarBano, ENT_QUOTES)?>" placeholder="Nombre, marca o tipo..." style="max-width:320px;padding:10px;border:1px solid #f5d5e2;border-radius:12px">
  <button class="btn-pink" type="submit">Buscar</button>
  <a class="btn-lightpink" href="productos.php#bano">Ver todos</a>
</form>
<div class="cards">
<?php if ($productosBano && $productosBano->num_rows): while ($pb = $productosBano->fetch_assoc()): ?>
<article class="card-cute">
  <img class="imagen-producto" src="<?=htmlspecialchars($pb['foto_producto'] ?: 'pink.jpg', ENT_QUOTES)?>" alt="<?=htmlspecialchars($pb['nombre'], ENT_QUOTES)?>" onerror="this.src='pink.jpg'">
  <h3><?=htmlspecialchars($pb['nombre'])?></h3>
  <p><?=htmlspecialchars($pb['descripcion'] ?: $pb['tipo'])?></p>
  <span class="badge bg-danger-subtle text-danger">Baño y cuidado</span>
  <br><br>
  <div class="precio">$<?=number_format((float)$pb['costo_unitario'],2)?></div>
  <p class="stock"><?php if ((float)$pb['existencia'] > 0): ?>Disponibles: <?=htmlspecialchars(rtrim(rtrim(number_format((float)$pb['existencia'],2,'.',''),'0'),'.').' '.$pb['unidad'])?><?php else: ?><strong style="color:#bd5279">Agotado</strong><?php endif; ?></p>
  <?php if ($esAdminCatalogo): ?>
    <form method="POST" onsubmit="return confirm('¿Seguro que deseas eliminar este producto de baño del inventario?')" style="margin-top:12px">
      <input type="hidden" name="accion" value="admin_eliminar_bano">
      <input type="hidden" name="idarticulo" value="<?=(int)$pb['idproducto']?>">
      <button type="submit" class="btn-comprar" style="background:#bd5279">Eliminar producto</button>
    </form>
    <?php if ((float)$pb['existencia'] > 0): ?><a class="btn-comprar" style="display:block;text-decoration:none;background:#e982aa" href="ventas_inventario.php?tipo=bano&amp;id=<?=(int)$pb['idproducto']?>">🛍️ Vender a cliente</a><?php else: ?><button type="button" class="btn-comprar" disabled style="opacity:.55;cursor:not-allowed">Sin existencias para vender</button><?php endif; ?>
  <?php elseif ($esRecepcionista && (float)$pb['existencia'] > 0): ?>
    <a class="btn-comprar" style="display:block;text-decoration:none;background:#e982aa" href="ventas_inventario.php?tipo=bano&amp;id=<?=(int)$pb['idproducto']?>">🛍️ Vender a cliente</a>
  <?php elseif ($esEstilista && (float)$pb['existencia'] > 0): ?>
    <a class="btn-comprar" style="display:block;text-decoration:none;background:#e982aa" href="ventas_inventario.php?tipo=bano&amp;id=<?=(int)$pb['idproducto']?>">🛍️ Vender artículo de baño</a>
  <?php elseif (($rolActual ?? '') === 'cliente'): ?>
    <button type="button" class="btn-comprar" onclick="abrirCompra(this)">🛒 Comprar ahora</button>
    <div class="modal-compra" aria-hidden="true">
      <div class="contenido-modal" role="dialog" aria-modal="true" aria-label="Comprar producto de baño">
        <button type="button" class="cerrar-modal" onclick="cerrarCompra(this)" aria-label="Cerrar">×</button>
        <h2>Finalizar compra</h2>
        <p>Completa tus datos para comprar este producto.</p>
        <form method="POST" action="productos.php">
          <input type="hidden" name="accion" value="comprar_inventario">
          <input type="hidden" name="tipo_inventario" value="bano">
          <input type="hidden" name="idarticulo" value="<?=(int)$pb['idproducto']?>">
          <label>Cantidad:</label>
          <input class="form-control mb-2" type="number" name="cantidad" min="0.01" step="0.01" max="<?=htmlspecialchars((string)$pb['existencia'])?>" value="1" required>
          <label>Datos del cliente – nombre completo:</label>
          <input class="form-control mb-2" name="cliente_nombre" required maxlength="150" value="<?=htmlspecialchars($_SESSION['nombre'] ?? '')?>" placeholder="Nombre y apellidos">
          <label>Datos del cliente – teléfono:</label>
          <input class="form-control mb-2" type="tel" name="cliente_telefono" maxlength="40" required placeholder="Teléfono de contacto">
          <label>Datos del cliente – correo electrónico:</label>
          <input class="form-control mb-2" type="email" name="cliente_correo" maxlength="150" required placeholder="correo@ejemplo.com">
          <label>Datos del cliente – dirección:</label>
          <textarea class="form-control mb-2" name="cliente_direccion" maxlength="255" rows="2" required placeholder="Calle, número, colonia, municipio y referencias"></textarea>
          <label>Método de pago:</label>
          <select class="form-select mb-2" name="metodo_pago" required>
            <option value="">Selecciona cómo pagarás</option>
            <option value="Efectivo al recibir">Efectivo al recibir</option>
            <option value="Transferencia bancaria">Transferencia bancaria</option>
          </select>
          <small class="text-muted d-block mb-3">El pago con tarjeta en línea se habilitará al configurar las credenciales oficiales de Mercado Pago. No escribas datos de tarjeta en este sitio.</small>
          <button class="btn-comprar" type="submit">Confirmar pedido</button>
        </form>
      </div>
    </div>
  <?php endif; ?>
</article>
<?php endwhile; else: ?><p class="text-muted">Por el momento no hay productos de baño disponibles.</p><?php endif; ?>
</div>
</section>

<section class="mt-5" id="medicamentos">
<h2 class="section-title" id="medicamentos">💊 Medicamentos</h2>
<p class="section-subtitle">Medicamentos disponibles en el catálogo. La compra no sustituye la indicación del veterinario.</p>
<form class="panel mb-4" method="GET" style="display:flex;flex-wrap:wrap;align-items:end;gap:10px">
  <label class="fw-bold" for="buscar_medicamento">Buscar medicamento:</label>
  <input type="text" id="buscar_medicamento" name="buscar_medicamento" value="<?=htmlspecialchars($buscarMedicamento, ENT_QUOTES)?>" placeholder="Nombre, marca o presentación..." style="max-width:320px;padding:10px;border:1px solid #f5d5e2;border-radius:12px">
  <button class="btn-pink" type="submit">Buscar</button>
  <a class="btn-lightpink" href="productos.php#medicamentos">Ver todos</a>
</form>
<div class="cards">
<?php if ($medicamentosCatalogo && $medicamentosCatalogo->num_rows): while ($pm = $medicamentosCatalogo->fetch_assoc()): ?>
<article class="card-cute">
  <img class="imagen-producto" src="<?=htmlspecialchars($pm['imagen_url'] ?: 'pink.jpg', ENT_QUOTES)?>" alt="<?=htmlspecialchars($pm['nombre'], ENT_QUOTES)?>" onerror="this.src='pink.jpg'">
  <h3><?=htmlspecialchars($pm['nombre'])?></h3>
  <p><?=htmlspecialchars(trim(($pm['presentacion'] ?? '').' '.($pm['descripcion'] ?? '')))?></p>
  <span class="badge bg-danger-subtle text-danger">Medicamento</span>
  <br><br>
  <div class="precio">$<?=number_format((float)$pm['costo_unitario'],2)?></div>
  <p class="stock"><?php if ((float)$pm['existencia'] > 0): ?>Disponibles: <?=htmlspecialchars(rtrim(rtrim(number_format((float)$pm['existencia'],2,'.',''),'0'),'.').' '.$pm['unidad'])?><?php else: ?><strong style="color:#bd5279">Agotado</strong><?php endif; ?></p>
  <?php if ($esAdminCatalogo): ?>
    <form method="POST" onsubmit="return confirm('¿Seguro que deseas eliminar este medicamento del inventario?')" style="margin-top:12px">
      <input type="hidden" name="accion" value="admin_eliminar_medicamento">
      <input type="hidden" name="idarticulo" value="<?=(int)$pm['idmedicamento']?>">
      <button type="submit" class="btn-comprar" style="background:#bd5279">Eliminar producto</button>
    </form>
    <?php if ((float)$pm['existencia'] > 0): ?><a class="btn-comprar" style="display:block;text-decoration:none;background:#e982aa" href="ventas_inventario.php?tipo=medicamento&amp;id=<?=(int)$pm['idmedicamento']?>">🛍️ Vender a cliente</a><?php else: ?><button type="button" class="btn-comprar" disabled style="opacity:.55;cursor:not-allowed">Sin existencias para vender</button><?php endif; ?>
  <?php elseif ($esRecepcionista && (float)$pm['existencia'] > 0): ?>
    <a class="btn-comprar" style="display:block;text-decoration:none;background:#e982aa" href="ventas_inventario.php?tipo=medicamento&amp;id=<?=(int)$pm['idmedicamento']?>">🛍️ Vender a cliente</a>
  <?php elseif ($esVeterinario && (float)$pm['existencia'] > 0): ?>
    <a class="btn-comprar" style="display:block;text-decoration:none;background:#e982aa" href="ventas_inventario.php?tipo=medicamento&amp;id=<?=(int)$pm['idmedicamento']?>">💊 Vender medicamento</a>
  <?php elseif (($rolActual ?? '') === 'cliente'): ?>
    <button type="button" class="btn-comprar" onclick="abrirCompra(this)">🛒 Comprar ahora</button>
    <div class="modal-compra" aria-hidden="true">
      <div class="contenido-modal" role="dialog" aria-modal="true" aria-label="Comprar medicamento">
        <button type="button" class="cerrar-modal" onclick="cerrarCompra(this)" aria-label="Cerrar">×</button>
        <h2>Finalizar compra</h2>
        <p>Completa tus datos para comprar este medicamento.</p>
        <form method="POST" action="productos.php">
          <input type="hidden" name="accion" value="comprar_inventario">
          <input type="hidden" name="tipo_inventario" value="medicamento">
          <input type="hidden" name="idarticulo" value="<?=(int)$pm['idmedicamento']?>">
          <label>Cantidad:</label>
          <input class="form-control mb-2" type="number" name="cantidad" min="0.01" step="0.01" max="<?=htmlspecialchars((string)$pm['existencia'])?>" value="1" required>
          <label>Datos del cliente – nombre completo:</label>
          <input class="form-control mb-2" name="cliente_nombre" required maxlength="150" value="<?=htmlspecialchars($_SESSION['nombre'] ?? '')?>" placeholder="Nombre y apellidos">
          <label>Datos del cliente – teléfono:</label>
          <input class="form-control mb-2" type="tel" name="cliente_telefono" maxlength="40" required placeholder="Teléfono de contacto">
          <label>Datos del cliente – correo electrónico:</label>
          <input class="form-control mb-2" type="email" name="cliente_correo" maxlength="150" required placeholder="correo@ejemplo.com">
          <label>Datos del cliente – dirección:</label>
          <textarea class="form-control mb-2" name="cliente_direccion" maxlength="255" rows="2" required placeholder="Calle, número, colonia, municipio y referencias"></textarea>
          <label>Método de pago:</label>
          <select class="form-select mb-2" name="metodo_pago" required>
            <option value="">Selecciona cómo pagarás</option>
            <option value="Efectivo al recibir">Efectivo al recibir</option>
            <option value="Transferencia bancaria">Transferencia bancaria</option>
          </select>
          <small class="text-muted d-block mb-3">El pago con tarjeta en línea se habilitará al configurar las credenciales oficiales de Mercado Pago. No escribas datos de tarjeta en este sitio.</small>
          <button class="btn-comprar" type="submit">Confirmar pedido</button>
        </form>
      </div>
    </div>
  <?php endif; ?>
</article>
<?php endwhile; else: ?><p class="text-muted">Por el momento no hay medicamentos disponibles.</p><?php endif; ?>
</div>
</section>

</main>


<!-- PIE DE PÁGINA -->

<footer class="footer">

Veterinaria Patitas · Cuidamos con amor ♡

</footer>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>

<script>
function abrirCompra(btn){
  const modal = btn.nextElementSibling;
  if (!modal || !modal.classList.contains('modal-compra')) return;
  modal.classList.add('abierto');
  modal.setAttribute('aria-hidden','false');
  document.body.classList.add('modal-compra-abierta');
}
function cerrarCompra(btn){
  const modal = btn.closest('.modal-compra');
  if (!modal) return;
  modal.classList.remove('abierto');
  modal.setAttribute('aria-hidden','true');
  document.body.classList.remove('modal-compra-abierta');
}
document.querySelectorAll('.modal-compra').forEach(modal=>modal.addEventListener('click',e=>{
  if(e.target===modal){
    modal.classList.remove('abierto');
    modal.setAttribute('aria-hidden','true');
    document.body.classList.remove('modal-compra-abierta');
  }
}));
document.addEventListener('keydown',e=>{
  if(e.key==='Escape'){
    document.querySelectorAll('.modal-compra.abierto').forEach(m=>{
      m.classList.remove('abierto');
      m.setAttribute('aria-hidden','true');
    });
    document.body.classList.remove('modal-compra-abierta');
  }
});
</script>
</body>
</html>

<?php

$stmt->close();

?>