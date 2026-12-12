<?php
session_start();
$rol=strtolower(trim((string)($_SESSION['rol']??'')));
$puesto=mb_strtolower(trim((string)($_SESSION['puesto']??'')), 'UTF-8');
$esAdmin=$rol==='administrador';
$esRecepcion=$rol==='empleado' && $puesto==='recepcionista';
$esVeterinario=$rol==='empleado' && $puesto==='veterinario';
$esEstilista=$rol==='empleado' && in_array($puesto, ['estilista','estilista para mascotas'], true);
$puedeVenderBano=$esAdmin || $esRecepcion || $esEstilista;
$puedeVenderMedicamentos=$esAdmin || $esRecepcion || $esVeterinario;
if(!isset($_SESSION['usuario']) || !($puedeVenderBano || $puedeVenderMedicamentos)){http_response_code(403);exit('No tienes permiso para vender estos artículos.');}
require_once 'conexion.php';
$conexion->query("CREATE TABLE IF NOT EXISTS ventas_inventario (
 idventa INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tipo_inventario ENUM('bano','medicamento') NOT NULL,
 idarticulo INT UNSIGNED NULL,
 nombre_articulo VARCHAR(160) NOT NULL,
 cantidad INT UNSIGNED NOT NULL,
 precio_unitario DECIMAL(10,2) NOT NULL,
 total DECIMAL(10,2) NOT NULL,
 cliente_nombre VARCHAR(150) NOT NULL,
 cliente_telefono VARCHAR(40) NULL,
 metodo_pago VARCHAR(60) NOT NULL,
 vendido_por VARCHAR(100) NOT NULL,
 fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_venta_inv_fecha(fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$mensaje=''; $error=false;
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['accion']??'')==='vender'){
 $tipo=$_POST['tipo_inventario']??''; $id=filter_var($_POST['idarticulo']??null,FILTER_VALIDATE_INT); $cantidad=filter_var($_POST['cantidad']??null,FILTER_VALIDATE_INT);
 $cliente=trim($_POST['cliente_nombre']??''); $telefono=trim($_POST['cliente_telefono']??''); $pago=trim($_POST['metodo_pago']??'');
 if(!in_array($tipo,['bano','medicamento'],true)||($tipo==='bano'&&!$puedeVenderBano)||($tipo==='medicamento'&&!$puedeVenderMedicamentos)||!$id||!$cantidad||$cantidad<1||$cliente===''||!in_array($pago,['Efectivo','Transferencia','Tarjeta'],true)){$mensaje='Completa correctamente los datos de la venta.';$error=true;}
 else{
  try{
   $conexion->begin_transaction();
   if($tipo==='bano'){
    $q=$conexion->prepare('SELECT nombre,existencia,costo_unitario,unidad FROM inventario_bano WHERE idproducto=? FOR UPDATE');
    $q->bind_param('i',$id);$q->execute();$art=$q->get_result()->fetch_assoc();
    if(!$art)throw new Exception('El artículo de baño no existe.');
    if((float)$art['existencia']<$cantidad)throw new Exception('Existencia insuficiente. Disponible: '.(int)$art['existencia'].' '.$art['unidad']);
    $u=$conexion->prepare('UPDATE inventario_bano SET existencia=existencia-? WHERE idproducto=? AND existencia>=?');$u->bind_param('idi',$cantidad,$id,$cantidad);$u->execute();
   }else{
    $q=$conexion->prepare('SELECT nombre,marca,presentacion,existencia,costo_unitario,unidad FROM inventario_medicamentos WHERE idmedicamento=? FOR UPDATE');
    $q->bind_param('i',$id);$q->execute();$art=$q->get_result()->fetch_assoc();
    if(!$art)throw new Exception('El medicamento no existe.');
    if((float)$art['existencia']<$cantidad)throw new Exception('Existencia insuficiente. Disponible: '.(int)$art['existencia'].' '.$art['unidad']);
    $u=$conexion->prepare('UPDATE inventario_medicamentos SET existencia=existencia-? WHERE idmedicamento=? AND existencia>=?');$u->bind_param('idi',$cantidad,$id,$cantidad);$u->execute();
   }
   if($u->affected_rows!==1)throw new Exception('No se pudo descontar la existencia.');
   $nombre=$art['nombre']; if($tipo==='medicamento' && !empty($art['presentacion']))$nombre.=' · '.$art['presentacion'];
   $precio=(float)$art['costo_unitario'];$total=round($precio*$cantidad,2);$usuario=(string)$_SESSION['usuario'];
   $ins=$conexion->prepare('INSERT INTO ventas_inventario(tipo_inventario,idarticulo,nombre_articulo,cantidad,precio_unitario,total,cliente_nombre,cliente_telefono,metodo_pago,vendido_por) VALUES(?,?,?,?,?,?,?,?,?,?)');
   $ins->bind_param('sisiddssss',$tipo,$id,$nombre,$cantidad,$precio,$total,$cliente,$telefono,$pago,$usuario);$ins->execute();$folio=$ins->insert_id;
   $conexion->commit();$mensaje='Venta registrada. Folio #'.$folio.' · Total: $'.number_format($total,2); 
  }catch(Throwable $e){try{$conexion->rollback();}catch(Throwable $ignore){}$mensaje=$e->getMessage();$error=true;}
 }
}
$bano=$puedeVenderBano?$conexion->query('SELECT idproducto,nombre,existencia,costo_unitario,unidad FROM inventario_bano WHERE existencia>=1 ORDER BY nombre'):false;
$meds=$puedeVenderMedicamentos?$conexion->query('SELECT idmedicamento,nombre,presentacion,existencia,costo_unitario,unidad FROM inventario_medicamentos WHERE existencia>=1 ORDER BY nombre'):false;
$historial=$conexion->query('SELECT * FROM ventas_inventario ORDER BY fecha DESC,idventa DESC LIMIT 100');
?>
<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Venta de artículos | Patitas</title><link rel="stylesheet" href="estilo.css"><link rel="stylesheet" href="paneles.css"><style>
.inv-wrap{max-width:1150px;margin:32px auto;padding:0 18px}.box{background:#fff;border:1px solid #f2d5e0;border-radius:18px;padding:22px;margin:18px 0;box-shadow:0 5px 18px #dc78a01a}.form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:13px}.form-grid label{display:block;color:#805065;font-weight:600}.form-grid input,.form-grid select{width:100%;padding:10px;border:1px solid #efc4d5;border-radius:10px}.btn{border:0;border-radius:10px;padding:11px 17px;background:#e889ad;color:#fff;font-weight:700;cursor:pointer}.notice{padding:12px;border-radius:10px;background:#fff1f6;color:#914464}.err{background:#fff0f0;color:#a83252}.table-wrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:750px}th,td{padding:10px;border-bottom:1px solid #f3dce5;text-align:left}th{background:#fff2f7;color:#a94f76}
</style></head><body><nav class="navbar"><a class="navbar-brand" href="<?= $esAdmin?'Administrador.php':'Empleados.php' ?>">🐾 Patitas</a><a class="nav-link" href="<?= $esAdmin?'Administrador.php':'Empleados.php' ?>">Volver al panel</a><a class="nav-link" href="productos.php">Catálogo general</a><a class="nav-link" href="cerrarSesion.php">Cerrar sesión</a></nav>
<main class="inv-wrap"><h1>🛍️ Venta de artículos de baño y medicamentos</h1><p>Registra ventas de los artículos disponibles según tu puesto. Cada venta descuenta automáticamente la cantidad del inventario y queda guardada en el historial.</p>
<?php if($mensaje!==''):?><p class="notice <?= $error?'err':'' ?>"><?=htmlspecialchars($mensaje)?></p><?php endif;?>
<section class="box"><h2>Registrar venta</h2><form method="POST" class="form-grid"><input type="hidden" name="accion" value="vender"><label>Tipo de artículo<select name="tipo_inventario" id="tipoInventario" required onchange="cambiarTipo()"><option value="">Selecciona</option><?php if($puedeVenderBano): ?><option value="bano">Artículo de baño</option><?php endif; ?><?php if($puedeVenderMedicamentos): ?><option value="medicamento">Medicamento</option><?php endif; ?></select></label><label>Artículo<select name="idarticulo" id="articulo" required><option value="">Primero selecciona el tipo</option></select></label><label>Cantidad<input type="number" name="cantidad" min="1" step="1" value="1" required></label><label>Nombre del cliente<input name="cliente_nombre" maxlength="150" required></label><label>Teléfono (opcional)<input name="cliente_telefono" maxlength="40"></label><label>Método de pago<select name="metodo_pago" required><option value="Efectivo">Efectivo</option><option value="Transferencia">Transferencia</option><option value="Tarjeta">Tarjeta</option></select></label><button class="btn" type="submit">Registrar venta ♡</button><p style="grid-column:1/-1;color:#805065;font-size:13px">El precio unitario utilizado es el registrado en el inventario. Verifica ese importe antes de confirmar la venta.</p></form></section>
<section class="box"><h2>Ventas recientes</h2><div class="table-wrap"><table><thead><tr><th>Folio</th><th>Fecha</th><th>Tipo</th><th>Artículo</th><th>Cantidad</th><th>Precio unitario</th><th>Total</th><th>Cliente</th><th>Pago</th><th>Vendedor</th></tr></thead><tbody><?php if($historial&&$historial->num_rows):while($v=$historial->fetch_assoc()):?><tr><td>#<?= (int)$v['idventa']?></td><td><?=htmlspecialchars(date('d/m/Y H:i',strtotime($v['fecha'])))?></td><td><?= $v['tipo_inventario']==='bano'?'Baño':'Medicamento'?></td><td><?=htmlspecialchars($v['nombre_articulo'])?></td><td><?= (int)$v['cantidad']?></td><td>$<?=number_format((float)$v['precio_unitario'],2)?></td><td><strong>$<?=number_format((float)$v['total'],2)?></strong></td><td><?=htmlspecialchars($v['cliente_nombre'])?></td><td><?=htmlspecialchars($v['metodo_pago'])?></td><td><?=htmlspecialchars($v['vendido_por'])?></td></tr><?php endwhile;else:?><tr><td colspan="10">Todavía no hay ventas de estos inventarios.</td></tr><?php endif;?></tbody></table></div></section></main>
<script>
const catalogos={bano:[<?php if($bano):while($p=$bano->fetch_assoc()):?>{id:<?= (int)$p['idproducto']?>,nombre:<?=json_encode($p['nombre'],JSON_UNESCAPED_UNICODE)?>,existencia:<?= (int)$p['existencia']?>,unidad:<?=json_encode($p['unidad'])?>,precio:<?=json_encode(number_format((float)$p['costo_unitario'],2,'.',''))?>},<?php endwhile;endif;?>],medicamento:[<?php if($meds):while($m=$meds->fetch_assoc()):?>{id:<?= (int)$m['idmedicamento']?>,nombre:<?=json_encode($m['nombre'].' · '.$m['presentacion'],JSON_UNESCAPED_UNICODE)?>,existencia:<?= (int)$m['existencia']?>,unidad:<?=json_encode($m['unidad'])?>,precio:<?=json_encode(number_format((float)$m['costo_unitario'],2,'.',''))?>},<?php endwhile;endif;?>]};
function cambiarTipo(){const tipo=document.getElementById('tipoInventario').value,sel=document.getElementById('articulo');sel.innerHTML='';const lista=catalogos[tipo]||[];if(!lista.length){sel.add(new Option('No hay artículos disponibles',''));return;}sel.add(new Option('Selecciona un artículo',''));lista.forEach(p=>sel.add(new Option(`${p.nombre} · ${p.existencia} ${p.unidad} · $${p.precio} c/u`,p.id)));}
const params=new URLSearchParams(location.search);const tipoInicial=params.get('tipo');const idInicial=params.get('id');if(tipoInicial && catalogos[tipoInicial]){document.getElementById('tipoInventario').value=tipoInicial;cambiarTipo();if(idInicial)document.getElementById('articulo').value=idInicial;document.querySelector('input[name=cliente_nombre]').focus();}
</script></body></html>
