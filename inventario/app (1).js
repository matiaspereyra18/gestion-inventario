const $=s=>document.querySelector(s);let U=null,cart=[],P=[],DEP=[];
const money=n=>'$ '+Number(n||0).toLocaleString('es-AR',{minimumFractionDigits:2,maximumFractionDigits:2});
function toast(t){const e=$('#toast');e.textContent=t;e.classList.add('show');setTimeout(()=>e.classList.remove('show'),2500)}
async function api(r,m='GET',b){const res=await fetch('api.php?r='+r,{method:m,headers:{'Content-Type':'application/json'},body:b?JSON.stringify(b):undefined});
  const d=await res.json();if(!res.ok){toast(d.error||'Error');throw d}return d}
const save=async(r,body,after)=>{try{await api(r,'POST',body);toast('Guardado');after&&after()}catch(e){}};
const table=(rows,cols)=>`<div class="tw"><table><tr>${cols.map(c=>`<th>${c[1]}</th>`).join('')}</tr>${rows.map(r=>`<tr>${cols.map(c=>`<td>${c[2]?c[2](r):r[c[0]]??''}</td>`).join('')}</tr>`).join('')}</table></div>`;
const val=id=>$('#'+id).value;
const form=(fields,fn,btn='Guardar')=>`<div class="grid">${fields.map(f=>`<label>${f[1]}${f[2]=='select'?`<select id="f_${f[0]}">${f[3]}</select>`:`<input id="f_${f[0]}" type="${f[2]||'text'}">`}</label>`).join('')}<button onclick="${fn}">${btn}</button></div>`;
const grab=ks=>Object.fromEntries(ks.map(k=>[k,val('f_'+k)]));
const opts=(a,l='nombre')=>a.map(x=>`<option value="${x.id}">${x[l]}</option>`).join('');

const MENU={Dashboard:['admin','cajero','deposito','contador'],POS:['admin','cajero'],Productos:['admin','deposito','cajero','contador'],Inventario:['admin','deposito'],Compras:['admin','deposito','contador'],Clientes:['admin','cajero','contador'],Proveedores:['admin','deposito','contador'],Caja:['admin','cajero'],Contabilidad:['admin','contador'],Auditoría:['admin']};


async function init(){$('#who').textContent=`${U.nombre} · ${U.rol}`;DEP=await api('depositos');
  $('#nav').innerHTML=Object.keys(MENU).filter(k=>MENU[k].includes(U.rol)).map(k=>`<a onclick="go('${k}')">${k}</a>`).join('');go('Dashboard')}
api('me').then(u=>{U=u;init()}).catch(()=>{document.body.innerHTML='<p style="padding:20px">No se pudo conectar con api.php. Revisa que Apache y MySQL estén activos y que la base "inventario" esté importada.</p>'});
function go(p){document.querySelectorAll('nav a').forEach(a=>a.classList.toggle('on',a.textContent==p));({Dashboard,POS,Productos,Inventario,Compras,Clientes:()=>Terceros('clientes'),Proveedores:()=>Terceros('proveedores'),Caja,Contabilidad,'Auditoría':Auditoria}[p])()}
const V=h=>$('#view').innerHTML=h;

async function Dashboard(){const [al,v]=await Promise.all([api('alertas').catch(()=>[]),api('ventas').catch(()=>[])]);const hoy=new Date().toISOString().slice(0,10);
  const th=v.filter(x=>x.fecha.startsWith(hoy)).reduce((s,x)=>s+ +x.total,0);
  V(`<div class="grid"><div class="card"><div>Ventas de hoy</div><div class="kpi">${money(th)}</div></div><div class="card"><div>Productos con bajo stock</div><div class="kpi ${al.length?'low':''}">${al.length}</div></div></div>
  <div class="card"><h3>Alertas de bajo stock</h3>${table(al,[['sku','SKU'],['nombre','Producto'],['stock','Stock'],['stock_min','Mínimo']])}</div>`)}

async function POS(){P=await api('productos');cart=[];const cl=await api('clientes');
  V(`<div class="two"><div class="card"><h3>Punto de venta</h3><input id="scan" placeholder="Escanear código de barras / SKU y Enter" onkeydown="scan(event)" autofocus><div id="cart"></div></div>
  <div class="card"><h3>Cobro</h3><div class="grid" style="grid-template-columns:1fr"><label>Cliente (obligatorio para crédito)<select id="cli"><option value="">Consumidor final</option>${opts(cl)}</select></label>
  <label>Depósito<select id="dep">${opts(DEP)}</select></label><label>Comprobante<select id="tipo"><option value="ticket">Ticket</option><option value="factura">Factura</option></select></label>
  <label>Efectivo<input id="p_efectivo" type="number" value="0"></label><label>Tarjeta<input id="p_tarjeta" type="number" value="0"></label><label>Transferencia<input id="p_transferencia" type="number" value="0"></label>
  <small>Lo no pagado queda como crédito local.</small><button onclick="cobrar()">Cobrar</button></div></div></div>`);drawCart()}
function scan(e){if(e.key!='Enter')return;const c=e.target.value.trim();const p=P.find(x=>x.barcode==c||x.sku==c)||P.find(x=>x.nombre.toLowerCase().includes(c.toLowerCase()));
  if(!p)return toast('Producto no encontrado');const l=cart.find(x=>x.id==p.id);l?l.cantidad++:cart.push({...p,cantidad:1});e.target.value='';drawCart()}
function drawCart(){const t=cart.reduce((s,l)=>s+l.cantidad*l.precio,0);$('#cart').innerHTML=table(cart,[['nombre','Producto'],['precio','Precio',r=>money(r.precio)],['c','Cant.',r=>`<input style="width:70px" type="number" value="${r.cantidad}" onchange="cart.find(x=>x.id==${r.id}).cantidad=+this.value;drawCart()">`],['s','Subtotal',r=>money(r.cantidad*r.precio)],['x','',r=>`<a onclick="cart=cart.filter(x=>x.id!=${r.id});drawCart()">✕</a>`]])+`<h2>Total: ${money(t)}</h2>`;$('#scan')?.focus()}
async function cobrar(){if(!cart.length)return;const tot=cart.reduce((s,l)=>s+l.cantidad*l.precio,0);let pg=['efectivo','tarjeta','transferencia'].map(m=>({medio:m,monto:+val('p_'+m)})).filter(p=>p.monto>0);if(!pg.length&&!val('cli'))pg=[{medio:'efectivo',monto:tot}];try{const r=await api('ventas','POST',{cliente_id:val('cli')||null,deposito_id:val('dep'),tipo:val('tipo'),items:cart.map(l=>({producto_id:l.id,cantidad:l.cantidad,precio:l.precio})),
  pagos:pg});toast(`Venta #${r.id} registrada · ${money(r.total)}`);POS()}catch(e){}}

async function Productos(){const [ps,cs]=await Promise.all([api('productos'),api('categorias')]);const w=['admin','deposito'].includes(U.rol);
  V((w?`<div class="card"><h3>Nuevo producto</h3>${form([['sku','SKU'],['barcode','Cód. barras'],['nombre','Nombre'],['descripcion','Descripción'],['categoria_id','Categoría','select',opts(cs)],['marca','Marca'],['unidad','Unidad'],['costo','Costo','number'],['precio','Precio venta','number'],['stock_min','Stock mín.','number'],['stock_max','Stock máx.','number']],'saveProd()')}</div>`:'')+
  `<div class="card">${table(ps,[['sku','SKU'],['barcode','Barras'],['nombre','Nombre'],['categoria','Categoría'],['costo','Costo',r=>money(r.costo)],['precio','Precio',r=>money(r.precio)],['stock','Stock',r=>`<span class="${+r.stock<=+r.stock_min?'low':''}">${+r.stock}</span>`],['x','',r=>w?`<a onclick="delProd(${r.id})">Eliminar</a>`:'']])}</div>`)}
const saveProd=()=>save('productos',grab(['sku','barcode','nombre','descripcion','categoria_id','marca','unidad','costo','precio','stock_min','stock_max']),Productos);
async function delProd(id){if(confirm('¿Eliminar producto?')){await api('productos&id='+id,'DELETE');Productos()}}

async function Inventario(){const [ps,st,mv]=await Promise.all([api('productos'),api('stock'),api('movimientos')]);const po=opts(ps);
  V(`<div class="card"><h3>Ajuste de inventario</h3>${form([['producto_id','Producto','select',po],['deposito_id','Depósito','select',opts(DEP)],['cantidad_real','Cantidad real','number']],"save('ajuste',grab(['producto_id','deposito_id','cantidad_real']),Inventario)",'Ajustar')}
  <h3>Transferencia entre depósitos</h3>${form([['tp','Producto','select',po],['origen','Origen','select',opts(DEP)],['destino','Destino','select',opts(DEP)],['cantidad','Cantidad','number']],"save('transferencia',{producto_id:val('f_tp'),...grab(['origen','destino','cantidad'])},Inventario)",'Transferir')}</div>
  <div class="card"><h3>Stock por depósito</h3>${table(st,[['sku','SKU'],['nombre','Producto'],['deposito','Depósito'],['cantidad','Cantidad']])}</div>
  <div class="card"><h3>Historial de movimientos</h3>${table(mv,[['fecha','Fecha'],['producto','Producto'],['deposito','Depósito'],['tipo','Tipo'],['cantidad','Cant.'],['ref','Ref.']])}</div>`)}

let OC=[];async function Compras(){const [ps,pv,cs,cxp]=await Promise.all([api('productos'),api('proveedores'),api('compras'),api('cxp').catch(()=>[])]);OC=[];
  V(`<div class="card"><h3>Nueva orden de compra</h3>${form([['prov','Proveedor','select',opts(pv)],['cdep','Depósito','select',opts(DEP)],['cprod','Producto','select',opts(ps)],['ccant','Cantidad','number'],['ccosto','Costo unit.','number']],'addOC()','Agregar ítem')}<div id="oc"></div><button onclick="sendOC()">Crear orden</button></div>
  <div class="card"><h3>Órdenes</h3>${table(cs,[['id','#'],['proveedor','Proveedor'],['estado','Estado'],['total','Total',r=>money(r.total)],['saldo','Saldo',r=>money(r.saldo)],['x','',r=>(r.estado=='pendiente'?`<a onclick="recibir(${r.id})">Recibir</a> `:'')+(+r.saldo>0&&r.estado=='recibida'?`<a onclick="pagar(${r.id})">Pagar</a>`:'')]])}</div>`)}
function addOC(){OC.push({producto_id:val('f_cprod'),cantidad:+val('f_ccant'),costo:+val('f_ccosto')});$('#oc').innerHTML=OC.length+' ítems agregados'}
const sendOC=()=>save('compras',{proveedor_id:val('f_prov'),deposito_id:val('f_cdep'),items:OC},Compras);
const recibir=id=>save('recibir_compra',{id},Compras);
const pagar=id=>{const m=prompt('Monto a pagar');if(m)save('pagar',{compra_id:id,monto:+m,medio:'efectivo'},Compras)};

async function Terceros(t){const rows=await api(t);const c=t=='clientes';
  V(`<div class="card"><h3>Nuevo</h3>${form([['nombre','Nombre'],['documento','Documento'],['telefono','Teléfono'],['email','Email'],...(c?[['limite_credito','Límite crédito','number']]:[])],`save('${t}',grab(['nombre','documento','telefono','email'${c?",'limite_credito'":''}]),()=>Terceros('${t}'))`)}</div>
  <div class="card">${table(rows,[['nombre','Nombre'],['documento','Documento'],['telefono','Teléfono'],['email','Email'],...(c?[['limite_credito','Límite',r=>money(r.limite_credito)]]:[])])}</div>
  ${c?'<div class="card"><h3>Cuentas por cobrar</h3><div id="cxc"></div></div>':''}`);
  if(c){const d=await api('cxc');$('#cxc').innerHTML=table(d,[['id','Venta'],['cliente','Cliente'],['saldo','Saldo',r=>money(r.saldo)],['x','',r=>`<a onclick="cobro(${r.id})">Cobrar</a>`]])}}
const cobro=id=>{const m=prompt('Monto cobrado');if(m)save('cobrar',{venta_id:id,monto:+m,medio:'efectivo'},()=>Terceros('clientes'))};

async function Caja(){const c=await api('caja');const ab=c.id;
  V(`<div class="card"><h3>Arqueo de caja</h3>${ab?`<p>Abierta desde ${c.apertura} · Apertura ${money(c.monto_apertura)} · <b>Esperado en caja: ${money(c.esperado)}</b></p>
  ${form([['tipo','Movimiento','select','<option value="entrada">Entrada</option><option value="salida">Salida</option>'],['monto','Monto','number'],['concepto','Concepto']],"save('caja',{accion:'mov',...grab(['tipo','monto','concepto'])},Caja)",'Registrar')}
  ${form([['real','Efectivo contado','number']],'cerrarCaja()','Cerrar caja')}`:form([['monto','Monto de apertura','number']],"save('caja',{accion:'abrir',monto:val('f_monto')},Caja)",'Abrir caja')}</div>`)}
async function cerrarCaja(){const r=await api('caja','POST',{accion:'cerrar',monto:+val('f_real')});alert(`Esperado ${money(r.esperado)}\nContado ${money(r.real)}\nDiferencia ${money(r.diferencia)}`);Caja()}

async function Contabilidad(){const [d,b,er,vt,mg]=await Promise.all([api('diario'),api('balance'),api('estado_resultados'),api('reporte_ventas'),api('margen')]);
  const ing=er.filter(x=>x.tipo=='ingreso').reduce((s,x)=>s+ +x.monto,0),eg=er.filter(x=>x.tipo=='egreso').reduce((s,x)=>s+ +x.monto,0);
  V(`<div class="grid"><div class="card">Ingresos<div class="kpi">${money(ing)}</div></div><div class="card">Egresos<div class="kpi">${money(eg)}</div></div><div class="card">Utilidad<div class="kpi">${money(ing-eg)}</div></div></div>
  <div class="card"><h3>Balance General (saldos por cuenta)</h3>${table(b,[['codigo','Código'],['nombre','Cuenta'],['tipo','Tipo'],['saldo','Saldo (Debe-Haber)',r=>money(r.saldo)]])}</div>
  <div class="card"><h3>Margen de utilidad por producto</h3>${table(mg,[['nombre','Producto'],['unidades','Unid.'],['ventas','Ventas',r=>money(r.ventas)],['utilidad','Utilidad',r=>money(r.utilidad)],['margen_pct','Margen %']])}</div>
  <div class="card"><h3>Ventas por día</h3>${table(vt,[['dia','Día'],['cantidad','Operaciones'],['total','Total',r=>money(r.total)]])}</div>
  <div class="card"><h3>Libro Diario</h3>${table(d,[['id','Asiento'],['fecha','Fecha'],['descripcion','Descripción'],['codigo','Cód.'],['cuenta','Cuenta'],['debe','Debe',r=>money(r.debe)],['haber','Haber',r=>money(r.haber)]])}</div>`)}
async function Auditoria(){const a=await api('auditoria');V(`<div class="card">${table(a,[['fecha','Fecha'],['usuario','Usuario'],['accion','Acción'],['detalle','Detalle']])}</div>`)}
