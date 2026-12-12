<?php
session_start(); if(($_SESSION['rol']??'')!=='administrador'){header('Location: inicioS.html');exit;} require_once 'conexion.php';
$id=(int)($_POST['idarticulo']??0); if($id>0){$s=$conexion->prepare('DELETE FROM articulos WHERE idarticulo=?');$s->bind_param('i',$id);$s->execute();} header('Location: productos.php?eliminado=1'); exit;
