<?php
header('Content-Type: text/plain; charset=utf-8');error_reporting(E_ALL);ini_set('display_errors','1');
echo "PHP ".PHP_VERSION.(version_compare(PHP_VERSION,'7.4','>=')?" OK":" -> NECESITA 7.4 o superior")."\n";
echo extension_loaded('pdo_mysql')?"pdo_mysql: OK\n":"pdo_mysql: FALTA (activa extension=pdo_mysql en php.ini)\n";
try{$db=new PDO('mysql:host=localhost;dbname=inventario;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);echo "Base 'inventario': OK\n";
 foreach(['usuarios','productos','stock','ventas','asientos','cuentas','depositos'] as $t)echo str_pad($t,12).': '.$db->query("SELECT COUNT(*) FROM $t")->fetchColumn()." filas\n";
}catch(Throwable $e){echo "ERROR BD: ".$e->getMessage()."\n";}
echo "\nAhora abre: api.php?r=me  (debe mostrar datos JSON)\n";
