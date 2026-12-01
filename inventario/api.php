<?php
// API RESTful simple: api.php?r=<recurso>  (GET/POST/DELETE). Ajusta credenciales de MySQL si hace falta.
session_start(); header('Content-Type: application/json; charset=utf-8');
define('AUTH_ACTIVA',false); // true => exige iniciar sesión (usuarios/roles)
try{$db=new PDO('mysql:host=localhost;dbname=inventario;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}catch(Throwable $e){http_response_code(500);die(json_encode(['error'=>'No conecta a MySQL/base inventario: '.$e->getMessage()]));}
if(!AUTH_ACTIVA&&empty($_SESSION['u']))$_SESSION['u']=['id'=>1,'nombre'=>'Administrador','rol'=>'admin'];
function q($s,$p=[]){global $db;$st=$db->prepare($s);$st->execute($p);return $st;}
function out($d,$c=200){http_response_code($c);echo json_encode($d);exit;}
function need(...$roles){if(empty($_SESSION['u']))out(['error'=>'No autenticado'],401);if($_SESSION['u']['rol']!='admin'&&!in_array($_SESSION['u']['rol'],$roles))out(['error'=>'Sin permiso'],403);}
function audit($a,$d){q('INSERT INTO auditoria(usuario_id,accion,detalle) VALUES(?,?,?)',[$_SESSION['u']['id']??null,$a,json_encode($d)]);}
function cta($c){return q('SELECT id FROM cuentas WHERE codigo=?',[$c])->fetchColumn();}
function asiento($desc,$ref,$l){ // $l = [[codigo,debe,haber],...]
  global $db; if(abs(array_sum(array_column($l,1))-array_sum(array_column($l,2)))>0.005)throw new Exception('Asiento descuadrado');
  q('INSERT INTO asientos(descripcion,ref) VALUES(?,?)',[$desc,$ref]);$id=$db->lastInsertId();
  foreach($l as $x)if($x[1]>0||$x[2]>0)q('INSERT INTO asiento_lineas(asiento_id,cuenta_id,debe,haber) VALUES(?,?,?,?)',[$id,cta($x[0]),round($x[1],2),round($x[2],2)]);}
function mover($pid,$dep,$tipo,$cant,$costo,$ref){ // $cant con signo
  q('INSERT INTO stock(producto_id,deposito_id,cantidad) VALUES(?,?,?) ON DUPLICATE KEY UPDATE cantidad=cantidad+?',[$pid,$dep,$cant,$cant]);
  if(q('SELECT cantidad FROM stock WHERE producto_id=? AND deposito_id=?',[$pid,$dep])->fetchColumn()<0)throw new Exception("Stock insuficiente (producto $pid)");
  q('INSERT INTO movimientos(producto_id,deposito_id,tipo,cantidad,costo,ref,usuario_id) VALUES(?,?,?,?,?,?,?)',[$pid,$dep,$tipo,$cant,$costo,$ref,$_SESSION['u']['id']??null]);}
function cuentaMedio($m){return $m=='efectivo'?'1.1.1':'1.1.2';}

$r=$_GET['r']??'';$m=$_SERVER['REQUEST_METHOD'];$in=json_decode(file_get_contents('php://input'),true)?:[];
try{ switch($r){
case 'login': $u=q('SELECT * FROM usuarios WHERE usuario=? AND activo=1',[$in['usuario']??''])->fetch();
  if(!$u||!password_verify($in['clave']??'',$u['clave']))out(['error'=>'Credenciales inválidas'],401);
  $_SESSION['u']=['id'=>$u['id'],'nombre'=>$u['nombre'],'rol'=>$u['rol']];audit('login',[]);out($_SESSION['u']);
case 'me': need(); out($_SESSION['u']);
case 'logout': session_destroy(); out(['ok'=>1]);

case 'productos': need('cajero','deposito','contador');
  if($m=='GET'){$s='%'.($_GET['q']??'').'%';
    out(q('SELECT p.*,c.nombre categoria,COALESCE((SELECT SUM(cantidad) FROM stock WHERE producto_id=p.id),0) stock FROM productos p LEFT JOIN categorias c ON c.id=p.categoria_id WHERE p.activo=1 AND (p.nombre LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?) ORDER BY p.nombre LIMIT 300',[$s,$s,$s])->fetchAll());}
  need('deposito'); $f=['sku','barcode','nombre','descripcion','categoria_id','marca','unidad','costo','precio','stock_min','stock_max'];$v=array_map(fn($k)=>$in[$k]??null,$f);
  if($m=='DELETE'){q('UPDATE productos SET activo=0 WHERE id=?',[$_GET['id']]);audit('producto_baja',$_GET);out(['ok'=>1]);}
  if(!empty($in['id'])){q('UPDATE productos SET '.implode('=?,',$f).'=? WHERE id=?',[...$v,$in['id']]);}
  else q('INSERT INTO productos('.implode(',',$f).') VALUES('.implode(',',array_fill(0,count($f),'?')).')',$v);
  audit('producto_guardar',$in);out(['ok'=>1]);
case 'categorias': need(); if($m=='POST'){need('deposito');q('INSERT INTO categorias(nombre) VALUES(?)',[$in['nombre']]);}out(q('SELECT * FROM categorias')->fetchAll());
case 'depositos': need(); if($m=='POST'){need();q('INSERT INTO depositos(nombre) VALUES(?)',[$in['nombre']]);}out(q('SELECT * FROM depositos')->fetchAll());
case 'stock': need('cajero','deposito','contador'); out(q('SELECT p.sku,p.nombre,d.nombre deposito,s.cantidad,p.stock_min FROM stock s JOIN productos p ON p.id=s.producto_id JOIN depositos d ON d.id=s.deposito_id ORDER BY p.nombre')->fetchAll());
case 'alertas': need('deposito','contador'); out(q('SELECT p.sku,p.nombre,p.stock_min,COALESCE(SUM(s.cantidad),0) stock FROM productos p LEFT JOIN stock s ON s.producto_id=p.id WHERE p.activo=1 GROUP BY p.id HAVING stock<=p.stock_min')->fetchAll());
case 'movimientos': need('deposito','contador'); out(q('SELECT m.*,p.nombre producto,d.nombre deposito FROM movimientos m JOIN productos p ON p.id=m.producto_id JOIN depositos d ON d.id=m.deposito_id ORDER BY m.id DESC LIMIT 200')->fetchAll());
case 'ajuste': need('deposito'); $s=(float)q('SELECT COALESCE(cantidad,0) FROM stock WHERE producto_id=? AND deposito_id=?',[$in['producto_id'],$in['deposito_id']])->fetchColumn();
  mover($in['producto_id'],$in['deposito_id'],'ajuste',$in['cantidad_real']-$s,0,'ajuste');audit('ajuste',$in);out(['ok'=>1]);
case 'transferencia': need('deposito'); $db->beginTransaction();
  mover($in['producto_id'],$in['origen'],'transf_out',-$in['cantidad'],0,'transf');mover($in['producto_id'],$in['destino'],'transf_in',$in['cantidad'],0,'transf');
  $db->commit();audit('transferencia',$in);out(['ok'=>1]);

case 'proveedores': case 'clientes': need('cajero','contador','deposito'); $t=$r;
  if($m=='POST'){$ex=$t=='clientes'?',limite_credito':'';$cols=['nombre','documento','telefono','email'];
    q("INSERT INTO $t(nombre,documento,telefono,email$ex) VALUES(?,?,?,?".($ex?',?':'').')',array_merge(array_map(fn($k)=>$in[$k]??null,$cols),$ex?[$in['limite_credito']??0]:[]));audit($t.'_alta',$in);}
  out(q("SELECT * FROM $t ORDER BY nombre")->fetchAll());

case 'compras': need('deposito','contador');
  if($m=='GET')out(q('SELECT c.*,p.nombre proveedor FROM compras c JOIN proveedores p ON p.id=c.proveedor_id ORDER BY c.id DESC LIMIT 100')->fetchAll());
  $db->beginTransaction();$t=0;foreach($in['items'] as $i)$t+=$i['cantidad']*$i['costo'];
  q('INSERT INTO compras(proveedor_id,deposito_id,total,saldo) VALUES(?,?,?,?)',[$in['proveedor_id'],$in['deposito_id'],$t,$t]);$id=$db->lastInsertId();
  foreach($in['items'] as $i)q('INSERT INTO compra_items(compra_id,producto_id,cantidad,costo) VALUES(?,?,?,?)',[$id,$i['producto_id'],$i['cantidad'],$i['costo']]);
  $db->commit();audit('orden_compra',['id'=>$id]);out(['id'=>$id]);
case 'recibir_compra': need('deposito'); $db->beginTransaction();
  $c=q('SELECT * FROM compras WHERE id=? FOR UPDATE',[$in['id']])->fetch(); if($c['estado']=='recibida')throw new Exception('Ya recibida');
  foreach(q('SELECT * FROM compra_items WHERE compra_id=?',[$c['id']])->fetchAll() as $i){
    $st=(float)q('SELECT COALESCE(SUM(cantidad),0) FROM stock WHERE producto_id=?',[$i['producto_id']])->fetchColumn();$co=(float)q('SELECT costo FROM productos WHERE id=?',[$i['producto_id']])->fetchColumn();
    $nuevo=$st>0?($st*$co+$i['cantidad']*$i['costo'])/($st+$i['cantidad']):$i['costo']; // costo promedio ponderado
    q('UPDATE productos SET costo=? WHERE id=?',[$nuevo,$i['producto_id']]);mover($i['producto_id'],$c['deposito_id'],'entrada',$i['cantidad'],$i['costo'],'compra#'.$c['id']);}
  q("UPDATE compras SET estado='recibida' WHERE id=?",[$c['id']]);
  asiento('Recepción compra #'.$c['id'],'compra#'.$c['id'],[['1.1.4',$c['total'],0],['2.1.1',0,$c['total']]]);
  $db->commit();audit('recepcion',$in);out(['ok'=>1]);

case 'ventas': need('cajero','contador');
  if($m=='GET')out(q('SELECT v.*,c.nombre cliente FROM ventas v LEFT JOIN clientes c ON c.id=v.cliente_id ORDER BY v.id DESC LIMIT 100')->fetchAll());
  need('cajero'); $db->beginTransaction(); $total=0;$costoT=0;$dep=$in['deposito_id']??1;
  foreach($in['items'] as &$i){$p=q('SELECT costo FROM productos WHERE id=?',[$i['producto_id']])->fetch();$i['costo']=$p['costo'];$total+=$i['cantidad']*$i['precio'];$costoT+=$i['cantidad']*$p['costo'];}unset($i);
  $pag=array_sum(array_column($in['pagos']??[],'monto'));$saldo=max(0,$total-$pag);$vuelto=max(0,$pag-$total);
  if($saldo>0){if(empty($in['cliente_id']))throw new Exception('Crédito requiere cliente');
    $deuda=(float)q('SELECT COALESCE(SUM(saldo),0) FROM ventas WHERE cliente_id=?',[$in['cliente_id']])->fetchColumn();$lim=(float)q('SELECT limite_credito FROM clientes WHERE id=?',[$in['cliente_id']])->fetchColumn();
    if($deuda+$saldo>$lim)throw new Exception('Supera el límite de crédito');}
  q('INSERT INTO ventas(tipo,cliente_id,deposito_id,total,saldo,usuario_id) VALUES(?,?,?,?,?,?)',[$in['tipo']??'ticket',$in['cliente_id']??null,$dep,$total,$saldo,$_SESSION['u']['id']]);$vid=$db->lastInsertId();
  foreach($in['items'] as $i){q('INSERT INTO venta_items(venta_id,producto_id,cantidad,precio,costo) VALUES(?,?,?,?,?)',[$vid,$i['producto_id'],$i['cantidad'],$i['precio'],$i['costo']]);mover($i['producto_id'],$dep,'salida',-$i['cantidad'],$i['costo'],'venta#'.$vid);}
  $l=[];$caja=q("SELECT id FROM cajas WHERE usuario_id=? AND estado='abierta'",[$_SESSION['u']['id']])->fetchColumn();
  foreach($in['pagos']??[] as $p){if($p['medio']=='efectivo'&&$vuelto>0){$d=min($vuelto,$p['monto']);$p['monto']-=$d;$vuelto-=$d;}if($p['monto']<=0)continue;q('INSERT INTO pagos(venta_id,medio,monto) VALUES(?,?,?)',[$vid,$p['medio'],$p['monto']]);$l[]=[cuentaMedio($p['medio']),$p['monto'],0];
    if($p['medio']=='efectivo'&&$caja)q("INSERT INTO caja_mov(caja_id,tipo,monto,concepto) VALUES(?,'entrada',?,?)",[$caja,$p['monto'],'Venta #'.$vid]);}
  if($saldo>0)$l[]=['1.1.3',$saldo,0]; $l[]=['4.1.1',0,$total];$l[]=['5.1.1',$costoT,0];$l[]=['1.1.4',0,$costoT]; // asiento automático
  asiento('Venta #'.$vid,'venta#'.$vid,$l);$db->commit();audit('venta',['id'=>$vid,'total'=>$total]);out(['id'=>$vid,'total'=>$total,'saldo'=>$saldo]);
case 'cobrar': need('cajero','contador'); $db->beginTransaction(); // cobro de cuenta por cobrar
  q('UPDATE ventas SET saldo=saldo-? WHERE id=? AND saldo>=?',[$in['monto'],$in['venta_id'],$in['monto']]);q('INSERT INTO pagos(venta_id,medio,monto) VALUES(?,?,?)',[$in['venta_id'],$in['medio'],$in['monto']]);
  asiento('Cobro venta #'.$in['venta_id'],'cobro#'.$in['venta_id'],[[cuentaMedio($in['medio']),$in['monto'],0],['1.1.3',0,$in['monto']]]);$db->commit();out(['ok'=>1]);
case 'pagar': need('contador'); $db->beginTransaction(); // pago a proveedor
  q('UPDATE compras SET saldo=saldo-? WHERE id=? AND saldo>=?',[$in['monto'],$in['compra_id'],$in['monto']]);q('INSERT INTO pagos(compra_id,medio,monto) VALUES(?,?,?)',[$in['compra_id'],$in['medio'],$in['monto']]);
  asiento('Pago compra #'.$in['compra_id'],'pago#'.$in['compra_id'],[['2.1.1',$in['monto'],0],[cuentaMedio($in['medio']),0,$in['monto']]]);$db->commit();out(['ok'=>1]);
case 'cxc': need('cajero','contador'); out(q('SELECT v.id,c.nombre cliente,v.total,v.saldo,v.fecha FROM ventas v JOIN clientes c ON c.id=v.cliente_id WHERE v.saldo>0')->fetchAll());
case 'cxp': need('contador'); out(q('SELECT c.id,p.nombre proveedor,c.total,c.saldo,c.fecha FROM compras c JOIN proveedores p ON p.id=c.proveedor_id WHERE c.saldo>0')->fetchAll());

case 'caja': need('cajero','contador'); $u=$_SESSION['u']['id'];
  $c=q("SELECT * FROM cajas WHERE usuario_id=? AND estado='abierta'",[$u])->fetch();
  if($m=='GET'){if($c)$c['esperado']=$c['monto_apertura']+q("SELECT COALESCE(SUM(IF(tipo='entrada',monto,-monto)),0) FROM caja_mov WHERE caja_id=?",[$c['id']])->fetchColumn();out($c?:new stdClass);}
  $a=$in['accion'];
  if($a=='abrir'&&!$c){q('INSERT INTO cajas(usuario_id,monto_apertura) VALUES(?,?)',[$u,$in['monto']]);}
  if($a=='mov'&&$c)q('INSERT INTO caja_mov(caja_id,tipo,monto,concepto) VALUES(?,?,?,?)',[$c['id'],$in['tipo'],$in['monto'],$in['concepto']]);
  if($a=='cerrar'&&$c){$e=$c['monto_apertura']+q("SELECT COALESCE(SUM(IF(tipo='entrada',monto,-monto)),0) FROM caja_mov WHERE caja_id=?",[$c['id']])->fetchColumn();
    q("UPDATE cajas SET estado='cerrada',cierre=NOW(),monto_real=?,monto_esperado=? WHERE id=?",[$in['monto'],$e,$c['id']]);out(['esperado'=>$e,'real'=>$in['monto'],'diferencia'=>$in['monto']-$e]);}
  audit('caja_'.$a,$in);out(['ok'=>1]);

case 'cuentas': need('contador'); out(q('SELECT * FROM cuentas ORDER BY codigo')->fetchAll());
case 'diario': need('contador'); out(q('SELECT a.id,a.fecha,a.descripcion,c.codigo,c.nombre cuenta,l.debe,l.haber FROM asientos a JOIN asiento_lineas l ON l.asiento_id=a.id JOIN cuentas c ON c.id=l.cuenta_id ORDER BY a.id DESC,l.id LIMIT 300')->fetchAll());
case 'mayor': need('contador'); out(q('SELECT a.fecha,a.descripcion,l.debe,l.haber,SUM(l.debe-l.haber) OVER(ORDER BY a.id,l.id) saldo FROM asiento_lineas l JOIN asientos a ON a.id=l.asiento_id WHERE l.cuenta_id=? ORDER BY a.id',[$_GET['cuenta']])->fetchAll());
case 'estado_resultados': need('contador'); $d=$_GET['desde']??'2000-01-01';$h=($_GET['hasta']??'2999-12-31').' 23:59:59';
  out(q("SELECT c.codigo,c.nombre,c.tipo,IF(c.tipo='ingreso',SUM(l.haber-l.debe),SUM(l.debe-l.haber)) monto FROM asiento_lineas l JOIN cuentas c ON c.id=l.cuenta_id JOIN asientos a ON a.id=l.asiento_id WHERE c.tipo IN('ingreso','egreso') AND a.fecha BETWEEN ? AND ? GROUP BY c.id",[$d,$h])->fetchAll());
case 'balance': need('contador'); out(q("SELECT c.codigo,c.nombre,c.tipo,SUM(l.debe-l.haber) saldo FROM asiento_lineas l JOIN cuentas c ON c.id=l.cuenta_id GROUP BY c.id ORDER BY c.codigo")->fetchAll());
case 'reporte_ventas': need('contador'); $d=$_GET['desde']??'2000-01-01';$h=($_GET['hasta']??'2999-12-31').' 23:59:59';
  out(q('SELECT DATE(fecha) dia,COUNT(*) cantidad,SUM(total) total FROM ventas WHERE fecha BETWEEN ? AND ? GROUP BY dia ORDER BY dia',[$d,$h])->fetchAll());
case 'margen': need('contador'); out(q('SELECT p.nombre,SUM(i.cantidad) unidades,SUM(i.cantidad*i.precio) ventas,SUM(i.cantidad*(i.precio-i.costo)) utilidad,ROUND(100*SUM(i.cantidad*(i.precio-i.costo))/NULLIF(SUM(i.cantidad*i.precio),0),1) margen_pct FROM venta_items i JOIN productos p ON p.id=i.producto_id GROUP BY p.id ORDER BY utilidad DESC')->fetchAll());
case 'auditoria': need(); out(q('SELECT a.*,u.usuario FROM auditoria a LEFT JOIN usuarios u ON u.id=a.usuario_id ORDER BY a.id DESC LIMIT 200')->fetchAll());
case 'usuarios': need(); if($m=='POST'){q('INSERT INTO usuarios(nombre,usuario,clave,rol) VALUES(?,?,?,?)',[$in['nombre'],$in['usuario'],password_hash($in['clave'],PASSWORD_DEFAULT),$in['rol']]);audit('usuario_alta',['u'=>$in['usuario']]);}
  out(q('SELECT id,nombre,usuario,rol,activo FROM usuarios')->fetchAll());
default: out(['error'=>'Ruta no encontrada'],404);
}}catch(Throwable $e){if($db->inTransaction())$db->rollBack();out(['error'=>$e->getMessage()],400);}
