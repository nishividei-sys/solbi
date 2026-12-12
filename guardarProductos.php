<?php
session_start();
if (!in_array($_SESSION['rol']??'', ['empleado','administrador'], true) || (($_SESSION['rol']??'')==='empleado' && ($_SESSION['puesto']??'')!=='Recepcionista')) { header('Location: inicioS.html'); exit; }
require_once 'conexion.php';
$nombre=trim($_POST['titulo']??''); $descripcion=trim($_POST['descripcion']??''); $precio=(float)($_POST['precio']??0); $stock=filter_var($_POST['stock']??null,FILTER_VALIDATE_INT); $categoria=trim($_POST['categoria']??''); $imagen=trim($_POST['imagen']??'');
if(!$nombre||!$categoria||$precio<=0||$stock===false||$stock<0){header('Location: Administrador.php?error=producto');exit;}
$s=$conexion->prepare('INSERT INTO articulos(titulo,descripcion,precio,stock,categoria,imagen) VALUES(?,?,?,?,?,?)');$s->bind_param('ssdiss',$nombre,$descripcion,$precio,$stock,$categoria,$imagen);$s->execute();header('Location: '.(($_SESSION['rol']==='administrador')?'Administrador.php':'productos.php').'?producto=ok');exit;
