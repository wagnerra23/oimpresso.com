/* financeiro-conferir-page.jsx — Financeiro › A conferir (rota fin-conferir, aba ao lado de Cobrança) (substitui /forja/motor/conferencia)
   Pedido [W] 2026-12-21: "pode me explicar isso e fazer um grande redesign? o que precisa ter aqui? e onde deve ficar?"
   e, sobre a proposta (mover para uma aba do Financeiro, regra fica no motor), "Sim, comece".
   ONDE: aba "A conferir" da Visão Unificada (/financeiro/unificado?lente=conferir). A regra continua no motor
   (ConferenciaDeCobrancas + idsBloqueados): a Jana segue sem cobrar o que está aqui. /forja/motor/conferencia redireciona.
   POR QUE, medido em produção (empresa 1, 2026-12-21): 1680 títulos numa página só, cerca de 2.500 linhas
   (672 mil caracteres de texto), 1600 deles "vencido há mais de um ano", nenhuma ação em lote.
   1) resumo em três grupos pelo que se faz com eles (contas antigas · dado errado · falta celular)
   2) cada título uma vez, motivos como etiquetas; filtro por motivo; busca; ordem; 50 por página
   3) lote: baixa como perda (só o dono, com prévia antes→depois e confirmação: mexe em valor), "pode cobrar assim"
      (só o dono), exportar; o financeiro manda a seleção para o dono decidir
   4) repetido: os gêmeos lado a lado, "manter este e cancelar os outros"
   5) falta celular: agrupar por cliente, um celular destrava todos os títulos dele
   6) gaveta do título em vez de pular para outra tela; valor mudado pelo financeiro espera o dono
   7) "Esperando você": valores que o financeiro mudou (rotas valor-pendente), só para o dono
   Refino 2026-12-21 ([W] "pode refinar mais"): cada cartão de grupo ganha a ação que resolve o grupo
   (contas antigas → escolher quais viram perda; dado errado → abre o de maior valor; falta celular →
   agrupa por cliente e põe o cursor no primeiro campo) · baixa como perda com corte por ano e prévia
   que se refaz · toda ação em massa tem Desfazer por 7 s · faixa de progresso do dia ("voltaram para
   a cobrança") · atraso escrito embaixo do vencimento · ordem "mais recente primeiro" · máscara do
   celular e Enter para salvar.
   Cores e tipo = Design System (prototipo-ui/design-system/colors_and_type.css, --color-*). Sidebar preta fixa
   (UI-0023). Alinhado ao Financeiro de produção em 2026-12-21 ([W] "compare com a tela em produção"),
   medido por estilo computado: título "Financeiro · Visão unificada" 22px, lentes Caixa/A receber/A pagar
   como seletor no canto, "A conferir" é aba ao lado de Cobrança, menu oklch(0.21 0.025 295) 260px,
   cabeçalho de tabela 10px maiúsculo, linha 34px. Dados de exemplo, gerados no próprio arquivo. Fonte = este arquivo (ADR 0438). Mora no app único oimpresso.com.html desde 2026-12-21
   ([W] "todo protótipo deveria ficar no protótipo do oimpresso"); o HTML solto foi removido. */
(function () {
  const MARKUP = `<div class="proto">
    <span>Protótipo, dados de exemplo. Ver como:</span>
    <span class="seg" role="group" aria-label="Papel"><button id="vDono" aria-pressed="true">Dono</button><button id="vFin" aria-pressed="false">Financeiro</button></span>
  </div>
  <p class="sub" id="sub"></p>
  <div class="prog" id="prog" hidden></div>
  <details class="feito" id="feito" hidden><summary id="feitoS"></summary><ul id="feitoL"></ul></details>


  <section class="espera" id="espera" aria-labelledby="esperaT">
    <h2 id="esperaT">Esperando você</h2>
    <p class="mut" style="margin:0 0 4px">Pedidos do financeiro: valores que mudaram (só valem para a cobrança depois que você confirmar) e contas que ele mandou você decidir.</p>
    <ul id="esperaL"></ul>
  </section>

  <div class="grupos" id="grupos"></div>
  <div class="chips" id="chips" role="group" aria-label="Motivos"></div>

  <div class="tools">
    <input type="search" id="busca" placeholder="Buscar cliente ou número do título" aria-label="Buscar">
    <select id="ordem" aria-label="Ordenar"><option value="valor">Maior valor primeiro</option><option value="recente">Mais recente primeiro (volta a cobrar logo)</option><option value="venc">Mais atrasado primeiro</option><option value="cli">Cliente de A a Z</option></select>
    <label><input type="checkbox" id="agrupar"> Agrupar por cliente</label>
  </div>

  <div class="tw"><table>
    <thead><tr><th style="width:36px"><input type="checkbox" id="todos" aria-label="Selecionar a página"></th><th>Cliente</th><th class="col-n">Título</th><th>Vencimento</th><th class="r">Em aberto</th><th>Por que está aqui</th><th class="col-a"></th></tr></thead>
    <tbody id="linhas"></tbody>
  </table></div>
  <p class="dica">Teclado: <span class="kbd">J</span> <span class="kbd">K</span> anda, <span class="kbd">X</span> marca, <span class="kbd">Enter</span> abre, <span class="kbd">Shift</span> + clique marca um trecho. <button class="btn g" id="ajuda" style="min-height:0;padding:0 4px;font-size:11.5px">Ver todos os atalhos</button></p>
  <div class="pag"><span id="pagInfo"></span><span><button class="btn" id="ant">Anterior</button> <button class="btn" id="prox">Próxima</button></span></div>
<span id="lenteN" hidden></span><span id="sbN" hidden></span>
<div class="lote" id="lote" hidden></div>
<div class="dw" id="dw" hidden></div>
<div class="modal" id="modal" hidden></div>
<div class="toast" id="toast" hidden role="status"></div>`;

  function iniciar(root, signal) {
    const on = (t, f) => document.addEventListener(t, f, { signal });

const $=s=>root.querySelector(s);
const esc=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const brl=v=>v.toLocaleString('pt-BR',{style:'currency',currency:'BRL'});
const dt=d=>d.split('-').reverse().join('/');

/* motivos = os 7 do ConferenciaDeCobrancas + a recusa "valor errado" do dono (UC-MOTOR-130); g = o que se faz com eles */
const M={
 vencido_ha_mais_de_um_ano:{r:'Mais de 1 ano vencido',g:'velho'},
 possivel_duplicado:{r:'Pode estar repetido',g:'erro'},
 baixas_cobrem_valor:{r:'Pagamentos já cobrem',g:'erro'},
 baixa_maior_que_valor:{r:'Pagamento maior',g:'erro'},
 valor_zero_ou_negativo:{r:'Valor zero',g:'erro'},
 vencimento_fora_do_normal:{r:'Vencimento estranho',g:'erro'},
 recusa_valor_errado:{r:'Você disse: valor errado',g:'erro'},
 sem_celular:{r:'Cliente sem celular',g:'cel'}};
const G={
 velho:{n:'Contas antigas',h:'Vencidas há mais de 1 ano. O normal é <b>dar baixa como perda</b> ou dizer que <b>pode cobrar</b>.',cls:'t-velho'},
 erro:{n:'Dado errado',h:'Repetido, valor ou vencimento estranho, pagamento a mais. <b>Arrume o título</b> na gaveta.',cls:'t-erro'},
 cel:{n:'Falta celular',h:'Sem celular a Jana não manda a cobrança. <b>Um celular destrava</b> todos os títulos do cliente.',cls:'t-cel'}};

/* dados de exemplo, determinísticos */
let s=7;const rnd=()=>(s=(s*16807)%2147483647)/2147483647;
const pick=a=>a[Math.floor(rnd()*a.length)];
const nomes=['Gráfica Aurora','Papelaria Ponto Azul','Studio Vértice','Placas Horizonte','Mercado Bom Preço','Clínica Viva Bem','Escola Pequeno Saber','Auto Peças Rota Sul','Pizzaria Forno Velho','Academia Movimento','Ótica Visão Clara','Farmácia Saúde Já','Construtora Alicerce','Padaria Trigo de Ouro','Imobiliária Casa Certa','Loja Estilo Livre','Pet Shop Amigo Fiel','Restaurante Sabor Caseiro','Associação de Moradores','Contabilidade Exata','Barbearia Navalha','Floricultura Jardim','Eventos Festa Boa','Distribuidora Vale'];
const clientes=Array.from({length:240},(_,i)=>({id:i+1,nome:nomes[i%nomes.length]+(i>=nomes.length?' '+(Math.floor(i/nomes.length)+1):'')+' '+pick(['LTDA','ME','']),cel:rnd()>.3}));
clientes.forEach(c=>c.nome=c.nome.trim());
const T=[];let id=1000;
function novo(c,venc,valor,mot){const v=Math.round(valor*100)/100;const t={id:id++,num:`1-${Math.floor(rnd()*99)+1}M-${Math.floor(rnd()*400)+1}`,c,venc,valor:v,aberto:v,mot:[...mot]};if(!c.cel)t.mot.push('sem_celular');T.push(t);return t}
const data=a=>`${a}-${String(Math.floor(rnd()*12)+1).padStart(2,'0')}-${String(Math.floor(rnd()*27)+1).padStart(2,'0')}`;
for(let i=0;i<1520;i++){const c=pick(clientes);const z=rnd()<.18;novo(c,data(2016+Math.floor(rnd()*9)),z?0:40+rnd()*rnd()*900,z?['vencido_ha_mais_de_um_ano','valor_zero_ou_negativo']:['vencido_ha_mais_de_um_ano'])}
for(let k=0;k<20;k++){const c=pick(clientes),v=[100,213,250,303,105][k%5],d=data(2016+k%2);const g=[0,1,2].map(()=>novo(c,d,v,['vencido_ha_mais_de_um_ano','possivel_duplicado']));g.forEach(t=>t.gemeos=g.filter(x=>x!==t).map(x=>x.id))}
for(let i=0;i<40;i++){novo(pick(clientes),data(2026),80+rnd()*600,[pick(['baixas_cobrem_valor','baixa_maior_que_valor','vencimento_fora_do_normal'])])}
const semCel=clientes.filter(c=>!c.cel);
for(let i=0;i<60;i++){novo(semCel[i%semCel.length],`2026-${10+Math.floor(rnd()*3)}-${String(Math.floor(rnd()*27)+1).padStart(2,'0')}`,90+rnd()*800,[])}
T[1585].mot=['recusa_valor_errado'];T[1586].mot=['recusa_valor_errado'];
const pedidos=[];
const espera=[{t:T[1590],para:Math.round(T[1590].valor*.8),quem:'Eliana',quando:'hoje, 09:12'},{t:T[1600],para:T[1600].valor+120,quem:'Eliana',quando:'ontem, 16:40'}];

/* estado */
let papel='dono',grupo=null,motivo=null,busca='',ordem='valor',agrupar=false,pag=0;const POR=50;const sel=new Set();
let cur=-1,ultSel=null;const feito=[];
const chave=t=>Math.min(t.id,...(t.gemeos||[]));
const hora=()=>{const d=new Date();return `${String(d.getHours()).padStart(2,'0')}:${String(d.getMinutes()).padStart(2,'0')}`};
const vivos=()=>T.filter(t=>!t.fora);
const doGrupo=(t,g)=>t.mot.some(m=>M[m].g===g);
function filtrados(){let l=vivos();
 if(grupo)l=l.filter(t=>doGrupo(t,grupo));
 if(motivo)l=l.filter(t=>t.mot.includes(motivo));
 if(busca){const b=busca.toLowerCase();l=l.filter(t=>t.c.nome.toLowerCase().includes(b)||t.num.toLowerCase().includes(b))}
 const f=ordem==='valor'?(a,b)=>b.aberto-a.aberto:ordem==='venc'?(a,b)=>a.venc.localeCompare(b.venc):ordem==='recente'?(a,b)=>b.venc.localeCompare(a.venc):(a,b)=>a.c.nome.localeCompare(b.c.nome);
 if(motivo==='possivel_duplicado'&&!agrupar)return [...l].sort((a,b)=>{const ka=l.filter(x=>chave(x)===chave(a)),kb=l.filter(x=>chave(x)===chave(b));return chave(a)===chave(b)?a.venc.localeCompare(b.venc)||a.id-b.id:f(ka[0],kb[0])||chave(a)-chave(b)});
 return [...l].sort(agrupar?(a,b)=>a.c.nome.localeCompare(b.c.nome)||f(a,b):f)}
const soma=l=>l.reduce((a,t)=>a+t.aberto,0);
const celInput=(c,ph)=>`<span class="cel"><input inputmode="tel" placeholder="${ph}" aria-label="Celular de ${esc(c.nome)}"><button class="btn" data-salva="${c.id}">Salvar</button></span>`;

function acao(t){
 if(t.mot.includes('possivel_duplicado'))return `<button class="btn" data-abre="${t.id}">Ver repetidos</button>`;
 if(t.mot.length===1&&t.mot[0]==='sem_celular')return celInput(t.c,'(00) 00000-0000');
 if(doGrupo(t,'erro'))return `<button class="btn" data-abre="${t.id}">Arrumar</button>`;
 return `<button class="btn g" data-abre="${t.id}">Abrir</button>`}

function render(){
 const v=vivos();const dono=papel==='dono';
 $('#lenteN').textContent=v.length;$('#sbN').textContent=v.length;
 $('#sub').textContent=`${v.length} títulos a receber parecem errados e somam ${brl(soma(v))} em aberto. A Jana não cobra nenhum deles até alguém arrumar ou ${dono?'você':'o dono'} dizer que pode cobrar assim.`;
 $('#espera').hidden=!dono||(!espera.length&&!pedidos.length);
 $('#esperaL').innerHTML=pedidos.map(p=>`<li><span><b>${esc(p.quem)}</b> mandou <b class="num">${p.n}</b> contas antigas para você decidir<br><span class="mut">${esc(p.quando)} · vencidas há mais de 1 ano</span></span><span><button class="btn p" data-cta="velho" data-pedido="1">Escolher quais viram perda</button></span></li>`).join('')+espera.map((e,i)=>`<li><span><b>${esc(e.t.c.nome)}</b> <span class="mut">nº ${esc(e.t.num)}</span><br><span class="mut">${esc(e.quem)} mudou de</span> <s class="num">${brl(e.t.valor)}</s> <span class="mut">para</span> <b class="num">${brl(e.para)}</b> <span class="mut">· ${esc(e.quando)}</span></span><span><button class="btn p" data-esp="${i}" data-ok="1">Confirmar valor novo</button> <button class="btn" data-esp="${i}">Manter o antigo</button></span></li>`).join('');
 $('#feito').hidden=!feito.length;
 $('#feitoS').textContent=`O que foi feito hoje (${feito.length})`;
 $('#feitoL').innerHTML=feito.map((f,i)=>`<li class="${f.desfeito?'desfeito':''}"><span><span class="mut num">${f.hora}</span> · ${esc(f.quem)}: ${esc(f.texto)}</span>${f.desfeito?'<span class="mut">desfeito</span>':`<button class="btn g" data-desf="${i}">Desfazer</button>`}</li>`).join('');
 const saiu=T.filter(t=>t.fora);
 $('#prog').hidden=!saiu.length;
 $('#prog').innerHTML=saiu.length?`<span><b class="num">${saiu.length}</b> título${saiu.length>1?'s saíram':' saiu'} da conferência hoje · <span class="num">${brl(saiu.filter(t=>t.destino==='cobrar').reduce((a,t)=>a+t.aberto,0))}</span> voltou para a cobrança</span><span class="barra" aria-hidden="true"><i style="width:${Math.max(1,Math.round(100*saiu.length/T.length))}%"></i></span><span class="num">${saiu.length/T.length<.01?'menos de 1%':Math.round(100*saiu.length/T.length)+'%'} do total</span>`:'';
 const cta={velho:dono?'Escolher quais viram perda':'Mandar ao dono decidir',erro:'Começar pelo de maior valor',cel:'Cadastrar por cliente'};
 $('#grupos').innerHTML=Object.entries(G).map(([k,g])=>{const l=v.filter(t=>doGrupo(t,k));return `<div class="gr${grupo===k?' on':''}"><button class="grf" aria-pressed="${grupo===k}" data-g="${k}"><span class="k">${g.n}</span><span class="v num">${l.length}</span><span class="num mut">${brl(soma(l))} em aberto</span><span class="barra"><i style="width:${Math.round(100*l.length/Math.max(v.length,1))}%"></i></span><span class="h">${l.length?g.h:'Nada aqui. Bom trabalho.'}</span></button>${l.length?`<button class="btn cta${k==='erro'||k==='cel'?' p':''}" data-cta="${k}">${cta[k]}</button>`:''}</div>`}).join('');
 const base=grupo?v.filter(t=>doGrupo(t,grupo)):v;
 $('#chips').innerHTML=`<button class="chip" aria-pressed="${!motivo}" data-m="">Todos<span class="num">${base.length}</span></button>`+Object.entries(M).filter(([,m])=>!grupo||m.g===grupo).map(([k,m])=>{const n=base.filter(t=>t.mot.includes(k)).length;return n?`<button class="chip" aria-pressed="${motivo===k}" data-m="${k}">${k==='recusa_valor_errado'&&!dono?'Dono disse: valor errado':m.r}<span class="num">${n}</span></button>`:''}).join('');
 const l=filtrados();const pags=Math.max(1,Math.ceil(l.length/POR));if(pag>=pags)pag=pags-1;
 const pg=l.slice(pag*POR,pag*POR+POR);
 let html='',ult=null;
 if(!l.length)html=`<tr><td colspan="7"><div class="vazio"><b>${v.length?'Nada com esse filtro.':'Nenhum título para conferir.'}</b>${v.length?'Tire o filtro ou mude a busca.':'Os títulos a receber passaram em todas as conferências. A Jana pode sugerir as cobranças normalmente.'}</div></td></tr>`;
 if(cur>=pg.length)cur=pg.length-1;
 let ultPar=null;
 for(const [i,t] of pg.entries()){
  if(motivo==='possivel_duplicado'&&!agrupar&&chave(t)!==ultPar){ultPar=chave(t);const p=l.filter(x=>chave(x)===ultPar);if(p.length>1)html+=`<tr class="par"><td></td><td colspan="6"><div class="gcli"><span>Parecem o mesmo: ${p.length} títulos de ${esc(t.c.nome)} · <span class="num">${brl(t.valor)}</span> cada</span><button class="btn" data-par="${ultPar}">Manter o mais antigo e cancelar ${p.length>2?'os outros '+(p.length-1):'o outro'}</button></div></td></tr>`}
  if(agrupar&&t.c!==ult){const d=l.filter(x=>x.c===t.c);html+=`<tr class="grupo-cli"><td></td><td colspan="6"><div class="gcli"><span>${esc(t.c.nome)} <span class="mut">· ${d.length} título${d.length>1?'s':''} · <span class="num">${brl(soma(d))}</span></span></span>${t.c.cel?'':celInput(t.c,`Celular destrava ${d.length>1?'os '+d.length:'o título'}`)}</div></td></tr>`;ult=t.c}
  html+=`<tr class="${sel.has(t.id)?'sel':''}${i===cur?' cur':''}" data-tr="${t.id}"><td><input type="checkbox" data-sel="${t.id}" ${sel.has(t.id)?'checked':''} aria-label="Selecionar o título ${esc(t.num)}"></td><td>${agrupar?'<span class="mut">↳</span>':`<span class="cli">${esc(t.c.nome)}</span>`}<div class="mut so-cel">nº ${esc(t.num)}</div></td><td class="col-n num">${esc(t.num)}</td><td class="num">${dt(t.venc)}<span class="atraso">${atraso(t.venc)}</span></td><td class="r num">${brl(t.aberto)}</td><td>${t.mot.map(m=>`<span class="tag ${m==='recusa_valor_errado'?'t-dono':G[M[m].g].cls}">${m==='recusa_valor_errado'&&!dono?'Dono disse: valor errado':M[m].r}</span>`).join('')}</td><td class="col-a">${acao(t)}</td></tr>`}
 $('#linhas').innerHTML=html;
 $('#pagInfo').textContent=l.length?`${pag*POR+1} a ${Math.min(l.length,pag*POR+POR)} de ${l.length} · ${brl(soma(l))}`:'';
 $('#ant').disabled=pag===0;$('#prox').disabled=pag>=pags-1;
 $('#todos').checked=pg.length>0&&pg.every(t=>sel.has(t.id));
 lote(l)}

function lote(l){
 const s=T.filter(t=>sel.has(t.id));$('#lote').hidden=!s.length;if(!s.length)return;
 const velhos=s.every(t=>t.mot.includes('vencido_ha_mais_de_um_ano'));
 $('#lote').innerHTML=`<span><b class="num">${s.length}</b> selecionado${s.length>1?'s':''} · <span class="num">${brl(soma(s))}</span></span>`+
 (l.length>s.length?`<button class="btn g" id="selTudo" style="color:inherit">Selecionar os ${l.length} do filtro</button>`:'')+
 (papel==='dono'?`<button class="btn p" id="perda" ${velhos?'':'disabled title="Baixa como perda só para contas vencidas há mais de 1 ano"'}>Dar baixa como perda</button><button class="btn" id="cobrar">Pode cobrar assim</button>`:`<button class="btn p" id="pedir">Mandar para o dono decidir</button>`)+
 `<button class="btn" id="csv">Exportar</button><button class="btn g" id="limpa" style="color:inherit" aria-label="Limpar seleção">✕</button>`}

const HOJE=Date.UTC(2026,11,21);
function atraso(iso){const [a,m,d]=iso.split('-').map(Number);const dias=Math.round((HOJE-Date.UTC(a,m-1,d))/864e5);
 if(dias<0)return `vence em ${-dias} dia${dias===-1?'':'s'}`;if(dias===0)return 'vence hoje';if(dias<60)return `${dias} dia${dias>1?'s':''} de atraso`;
 if(dias<730)return `${Math.round(dias/30)} meses de atraso`;return `${Math.floor(dias/365)} anos de atraso`}
let desfazer=null;
function toast(m,undo){const e=$('#toast');e.textContent=m;desfazer=undo||null;if(undo){const b=document.createElement('button');b.id='desfaz';b.textContent='Desfazer';e.append(b)}e.hidden=false;clearTimeout(toast.t);toast.t=setTimeout(()=>{e.hidden=true;desfazer=null},undo?7000:3400)}
/* tira da conferência guardando o estado de antes: a ação entra em "O que foi feito hoje" com Desfazer
   (no sistema: estorno da baixa, reabrir o cancelado, apagar a marcação; quem e quando ficam no histórico) */
function registra(texto,undo){const ent={hora:hora(),quem:papel==='dono'?'Você':'Eliana (financeiro)',texto,undo,desfeito:false};feito.unshift(ent);return ent}
function desfaz(ent){if(!ent||ent.desfeito)return;ent.undo();ent.desfeito=true;$('#toast').hidden=true;render();toast('Desfeito.')}
function tira(ids,msg,destino){const antes=ids.map(i=>T.find(x=>x.id===i)).filter(Boolean).map(t=>({t,fora:t.fora,mot:[...t.mot],destino:t.destino}));
 antes.forEach(({t})=>{t.fora=true;t.destino=destino;sel.delete(t.id)});
 const ent=registra(msg,()=>antes.forEach(a=>{a.t.fora=a.fora;a.t.mot=a.mot;a.t.destino=a.destino}));
 render();toast(msg,()=>desfaz(ent));return ent}

const explica=(t,m)=>({
 vencido_ha_mais_de_um_ano:`Venceu em ${dt(t.venc)} e segue aberto.`,
 possivel_duplicado:'Mesmo cliente, mesmo valor e vencimento a até 3 dias de outro título aberto.',
 baixas_cobrem_valor:'Os pagamentos já somam o valor do título, mas ele continua aberto.',
 baixa_maior_que_valor:'Um pagamento registrado é maior que o valor do título.',
 valor_zero_ou_negativo:'O título está com valor zero.',
 vencimento_fora_do_normal:'O vencimento está antes da data da venda.',
 recusa_valor_errado:'A cobrança deste título foi recusada pelo dono dizendo que o valor está errado.',
 sem_celular:'O cliente não tem celular cadastrado.'})[m];

function gaveta(t){
 const dono=papel==='dono';
 const gem=(t.gemeos||[]).map(i=>T.find(x=>x.id===i)).filter(x=>x&&!x.fora);
 const fila=filtrados(),pos=fila.indexOf(t);
 $('#dw').innerHTML=`<section role="dialog" aria-modal="true" aria-labelledby="dwT"><header><div><h2 id="dwT">${esc(t.c.nome)}</h2><div class="mut">Título nº ${esc(t.num)} · vence ${dt(t.venc)} · <span class="num">${brl(t.aberto)}</span> em aberto</div></div><span style="display:flex;gap:6px;align-items:start"><span class="pos num">${pos+1} de ${fila.length}</span><button class="btn g" id="fecha" aria-label="Fechar">✕</button></span></header><div class="corpo">
 <div class="bloco"><h3>Por que está aqui</h3>${t.mot.map(m=>`<p><span class="tag ${m==='recusa_valor_errado'?'t-dono':G[M[m].g].cls}">${M[m].r}</span> ${explica(t,m)}</p>`).join('')}<p class="mut">Enquanto estiver aqui, a Jana não cobra este título.</p></div>
 ${gem.length?`<div class="bloco"><h3>Títulos que parecem o mesmo</h3><div class="gemeo"><span><b>Este</b> · nº ${esc(t.num)} · ${dt(t.venc)}</span><span class="num">${brl(t.aberto)}</span></div>${gem.map(g=>`<div class="gemeo"><span>nº ${esc(g.num)} · ${dt(g.venc)}</span><span class="num">${brl(g.aberto)}</span></div>`).join('')}<p style="margin-top:10px"><button class="btn p" id="manter">Manter este e cancelar ${gem.length>1?'os outros '+gem.length:'o outro'}</button></p><p class="mut">Cancelar não apaga: o título fica no histórico como cancelado.</p></div>`:''}
 ${t.mot.includes('baixas_cobrem_valor')?`<div class="bloco"><h3>Pagamentos registrados</h3><dl class="kv"><dt>Pagamento 1</dt><dd class="num">${brl(t.valor/2)}</dd><dt>Pagamento 2</dt><dd class="num">${brl(t.valor/2)}</dd></dl><p style="margin-top:10px;display:flex;flex-wrap:wrap;gap:6px"><button class="btn p" id="quitar">Quitar com os pagamentos que já existem</button><button class="btn" data-ir="financeiro">Ver os pagamentos no Lançamentos</button></p></div>`:''}
 ${t.mot.includes('baixa_maior_que_valor')?`<div class="bloco"><h3>Pagamentos registrados</h3><dl class="kv"><dt>Valor do título</dt><dd class="num">${brl(t.valor)}</dd><dt>Pagamento em ${dt(t.venc)}</dt><dd class="num">${brl(t.valor)}</dd><dt>Pagamento repetido, 2 dias depois</dt><dd class="num">${brl(Math.round(t.valor*15)/100)}</dd><dt>Pago a mais</dt><dd class="num"><b>${brl(Math.round(t.valor*15)/100)}</b></dd></dl><p class="mut" style="margin-top:8px">O excedente se resolve no Lançamentos: estornar o pagamento repetido, devolver ao cliente ou deixar como crédito dele.</p><p style="margin-top:8px"><button class="btn p" data-ir="financeiro">Acertar os pagamentos no Lançamentos</button></p></div>`:''}
 ${t.mot.includes('sem_celular')?`<div class="bloco"><h3>Celular do cliente</h3>${celInput(t.c,'(00) 00000-0000')}<p class="mut">Vale para todos os títulos deste cliente.</p></div>`:''}
 <div class="bloco"><h3>Dados do título</h3><div class="duas"><label class="campo">Valor<input class="num" inputmode="decimal" value="${t.valor.toFixed(2).replace('.',',')}"></label><label class="campo">Vencimento<input type="date" value="${t.venc}"></label></div>${dono?'':'<p class="aviso" style="margin-top:10px">Valor mudado por você espera o dono confirmar antes de valer para a cobrança.</p>'}<p style="margin-top:10px"><button class="btn" id="salvaDados">Salvar</button></p></div>
 ${dono?`<div class="bloco"><h3>Está certo assim?</h3><label class="campo">Nota (opcional)<textarea maxlength="500" rows="2" placeholder="Ex.: combinado com o cliente para pagar em março."></textarea></label><p class="mut">A Jana volta a poder cobrar este título como ele está.</p></div>`:'<p class="mut">Se o título está certo do jeito que está, avise o dono: só ele libera a cobrança assim.</p>'}
 </div><footer><span style="margin-right:auto;display:flex;gap:4px"><button class="btn g" id="dwAnt" ${pos<=0?'disabled':''} aria-label="Título anterior (K)">← Anterior</button><button class="btn g" id="dwProx" ${pos>=fila.length-1?'disabled':''} aria-label="Próximo título (J)">Próximo →</button></span>${dono&&t.mot.includes('vencido_ha_mais_de_um_ano')?'<button class="btn d" id="perda1">Dar baixa como perda</button>':''}${dono?'<button class="btn p" id="certo">Pode cobrar assim</button>':''}<button class="btn" id="fecha2">Fechar</button></footer></section>`;
 $('#dw').hidden=false;$('#fecha').focus();
 const fecha=()=>{$('#dw').hidden=true};
 $('#fecha').onclick=fecha;$('#fecha2').onclick=fecha;$('#dw').onclick=e=>{if(e.target.id==='dw')fecha()};
 /* fila: depois de resolver, a gaveta já abre o próximo da lista (o resolvido saiu, o próximo ocupa a posição) */
 const segue=(p=pos)=>{const f=filtrados();if(f[p])gaveta(f[p]);else fecha()};
 $('#dwAnt').onclick=()=>segue(pos-1);$('#dwProx').onclick=()=>segue(pos+1);
 if($('#manter'))$('#manter').onclick=()=>{manterPar([t,...gem],t);segue()};
 if($('#quitar'))$('#quitar').onclick=()=>{tira([t.id],`Nº ${t.num} quitado com os pagamentos que já existiam.`,'quitado');segue()};
 if($('#certo'))$('#certo').onclick=()=>{tira([t.id],`Nº ${t.num} marcado como certo. A Jana pode cobrar.`,'cobrar');segue()};
 if($('#perda1'))$('#perda1').onclick=()=>{fecha();sel.clear();sel.add(t.id);perda()};
 $('#salvaDados').onclick=()=>{const nv=parseFloat(($('#dw input[inputmode=decimal]').value||'').replace(/\./g,'').replace(',','.'));if(!dono&&nv>0&&Math.abs(nv-t.valor)>0.004){const e={t,para:nv,quem:'Eliana',quando:'hoje, '+hora()};espera.unshift(e);registra(`Nº ${t.num}: valor ${brl(t.valor)} → ${brl(nv)}, esperando o dono.`,()=>{espera.splice(espera.indexOf(e),1)});render()}toast(dono?'Dados salvos. Se o título ficou certo, ele sai da conferência.':'Salvo. O valor novo espera o dono confirmar.');segue(pos+1)}}
/* repetidos: mantém um, cancela os outros; o mantido perde só o motivo "repetido" */
function manterPar(grupoT,fica){const outros=grupoT.filter(x=>x!==fica&&!x.fora);const motAntes=[...fica.mot];
 fica.mot=fica.mot.filter(m=>m!=='possivel_duplicado');const ids=outros.map(g=>g.id);if(!fica.mot.length)ids.push(fica.id);
 const ent=tira(ids,`Mantido o nº ${fica.num} de ${fica.c.nome}; ${outros.length} repetido${outros.length>1?'s':''} cancelado${outros.length>1?'s':''}.`,'cancelado');
 const u=ent.undo;ent.undo=()=>{u();fica.mot=motAntes}}

/* base = os títulos candidatos (seleção, ou todas as contas antigas pelo cartão); o corte por ano
   decide quais entram. A prévia antes→depois se refaz a cada troca: mexe em valor, então o dono vê antes. */
function perda(base){
 base=base||T.filter(t=>sel.has(t.id));
 const anos=[...new Set(base.map(t=>t.venc.slice(0,4)))].sort();
 let corte=anos[anos.length-1];
 $('#modal').innerHTML=`<section role="dialog" aria-modal="true" aria-labelledby="mT"><h2 id="mT">Dar baixa como perda</h2>
 <p style="margin:0">Cada título ganha uma baixa do tipo perda: sai do a receber e entra em <b>Perdas com clientes</b> no resultado. Nenhum dinheiro entra no caixa.</p>
 ${anos.length>1?`<label class="corte">Só os vencidos até o fim de <select id="corte">${anos.map(a=>`<option ${a===corte?'selected':''}>${a}</option>`).join('')}</select><span class="mut">os mais novos ficam na conferência</span></label>`:''}
 <div class="bloco" id="previa"></div>
 <p class="mut" style="margin:0" id="porAno"></p>
 <label style="display:flex;gap:8px;align-items:flex-start"><input type="checkbox" id="conf" style="margin-top:3px"> <span id="confT"></span></label>
 <div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap"><button class="btn" id="mNao">Voltar</button><button class="btn d" id="mSim" disabled></button></div></section>`;
 const escolhidos=()=>base.filter(t=>t.venc.slice(0,4)<=corte);
 const pinta=()=>{const s=escolhidos(),tot=soma(s),n=s.length,pl=n>1?'s':'';const resto=base.length-n;
  $('#previa').innerHTML=`<div class="ab"><span class="h"></span><span class="h">Antes</span><span class="h">Depois</span>
  <span>Títulos abertos que entram</span><b class="num">${n}</b><b class="num">0</b>
  <span>A receber destes títulos</span><b class="num">${brl(tot)}</b><b class="num">${brl(0)}</b>
  <span>Perdas com clientes</span><span class="mut">—</span><b class="num">+ ${brl(tot)}</b>
  ${resto?`<span>Ficam na conferência</span><b class="num">${resto}</b><b class="num">${resto}</b>`:''}</div>`;
  const por={};s.forEach(t=>{const a=t.venc.slice(0,4);por[a]=(por[a]||0)+1});
  $('#porAno').textContent='Por ano de vencimento: '+Object.entries(por).sort().map(([a,q])=>`${a}: ${q}`).join(' · ');
  $('#confT').textContent=`Conferi a lista e quero dar baixa como perda nestes ${n} título${pl}.`;
  $('#mSim').textContent=`Dar baixa em ${n} título${pl}`;$('#conf').checked=false;$('#mSim').disabled=true};
 pinta();
 $('#modal').hidden=false;$('#mNao').focus();
 if($('#corte'))$('#corte').onchange=e=>{corte=e.target.value;pinta()};
 $('#conf').onchange=e=>{$('#mSim').disabled=!e.target.checked};
 $('#mNao').onclick=()=>{$('#modal').hidden=true};
 $('#mSim').onclick=()=>{const s=escolhidos();$('#modal').hidden=true;tira(s.map(t=>t.id),`${s.length} título${s.length>1?'s':''} baixado${s.length>1?'s':''} como perda.`,'perda')}}

function salvaCel(b){
 const inp=b.parentElement.querySelector('input');const d=(inp.value||'').replace(/\D/g,'').replace(/^55(?=\d{10,11}$)/,'');
 if(d.length<10||d.length>11||(d.length===11&&d[2]!=='9')||(d.length===10&&!/[6-9]/.test(d[2]))){inp.setAttribute('aria-invalid','true');inp.focus();toast('Digite um celular com DDD, por exemplo (00) 90000-0000. Telefone fixo não serve.');return}
 const c=clientes.find(x=>x.id===+b.dataset.salva);c.cel=true;
 const n=T.filter(t=>t.c===c&&!t.fora&&t.mot.includes('sem_celular'));
 const antes=n.map(t=>({t,mot:[...t.mot],fora:t.fora,destino:t.destino}));
 registra(`Celular cadastrado para ${c.nome} (${n.length} título${n.length>1?'s':''}).`,()=>{c.cel=false;antes.forEach(a=>{a.t.mot=a.mot;a.t.fora=a.fora;a.t.destino=a.destino})});
 n.forEach(t=>{t.mot=t.mot.filter(m=>m!=='sem_celular');if(!t.mot.length){t.fora=true;t.destino='cobrar'}});
 const livres=n.filter(t=>t.fora).length,presos=n.length-livres;
 $('#dw').hidden=true;render();toast(`Celular salvo para ${c.nome}. ${livres} título${livres===1?'':'s'} voltou${livres===1?'':'ram'} para a cobrança${presos?`; ${presos} segue${presos>1?'m':''} aqui por outro motivo`:''}.`)}
/* máscara (00) 90000-0000 enquanto digita; o servidor normaliza de novo (CelularDoContato) */
root.addEventListener('input',e=>{const i=e.target;if(i.inputMode!=='tel')return;i.removeAttribute('aria-invalid');const d=i.value.replace(/\D/g,'').slice(0,11);
 i.value=d.length<3?d:d.length<7?`(${d.slice(0,2)}) ${d.slice(2)}`:d.length<11?`(${d.slice(0,2)}) ${d.slice(2,6)}-${d.slice(6)}`:`(${d.slice(0,2)}) ${d.slice(2,7)}-${d.slice(7)}`});
on('keydown',e=>{if(e.key==='Enter'&&e.target.inputMode==='tel'){const b=e.target.parentElement.querySelector('[data-salva]');if(b){e.preventDefault();b.click()}}});

root.addEventListener('click',e=>{const b=e.target.closest('button,input,tr');if(!b)return;const d=b.dataset;
 if(b.id==='desfaz'){const u=desfazer;desfazer=null;$('#toast').hidden=true;if(u)u();return}
 if(d.g!==undefined){grupo=grupo===d.g?null:d.g;motivo=null;pag=0;render();return}
 if(d.cta){const k=d.cta;grupo=k;motivo=null;pag=0;
  if(k==='velho'&&papel==='dono'){render();perda(vivos().filter(t=>t.mot.includes('vencido_ha_mais_de_um_ano')));return}
  if(k==='velho'){const n=vivos().filter(t=>doGrupo(t,'velho')).length;const p={n,quem:'Eliana (financeiro)',quando:'hoje, '+hora()};pedidos.unshift(p);const ent=registra(`${n} contas antigas mandadas ao dono decidir.`,()=>{pedidos.splice(pedidos.indexOf(p),1)});render();toast(`${n} contas antigas mandadas ao dono. Elas aparecem para ele em "Esperando você".`,()=>desfaz(ent));return}
  if(k==='erro'){ordem='valor';$('#ordem').value='valor';agrupar=false;$('#agrupar').checked=false;render();const p=filtrados()[0];if(p)gaveta(p);return}
  if(k==='cel'){agrupar=true;$('#agrupar').checked=true;motivo='sem_celular';render();const i=root.querySelector('.grupo-cli input');if(i){i.scrollIntoView({block:'center'});i.focus()}return}}
 if(d.m!==undefined){motivo=d.m||null;pag=0;render();return}
 if(d.esp!==undefined){const x=espera.splice(+d.esp,1)[0];if(d.ok){x.t.valor=x.para;x.t.aberto=x.para}render();toast(d.ok?'Valor novo confirmado.':'Mantido o valor antigo.');return}
 if(d.sel){const pgL=filtrados().slice(pag*POR,pag*POR+POR);
  if(e.shiftKey&&ultSel!==null){const a=pgL.findIndex(t=>t.id===ultSel),z=pgL.findIndex(t=>t.id===+d.sel);if(a>=0&&z>=0)pgL.slice(Math.min(a,z),Math.max(a,z)+1).forEach(t=>b.checked?sel.add(t.id):sel.delete(t.id))}
  else b.checked?sel.add(+d.sel):sel.delete(+d.sel);
  ultSel=+d.sel;cur=pgL.findIndex(t=>t.id===+d.sel);render();return}
 if(d.par){const g=vivos().filter(t=>chave(t)===+d.par).sort((a,z)=>a.venc.localeCompare(z.venc)||a.id-z.id);if(g.length)manterPar(g,g[0]);return}
 if(d.desf!==undefined){desfaz(feito[+d.desf]);return}
 if(d.ir){$('#dw').hidden=true;window.__selectRoute&&window.__selectRoute(d.ir);return}
 if(b.id==='ajuda'){ajuda();return}
 if(d.salva){salvaCel(b);return}
 if(d.abre){gaveta(T.find(t=>t.id===+d.abre));return}
 if(b.id==='todos'){filtrados().slice(pag*POR,pag*POR+POR).forEach(t=>b.checked?sel.add(t.id):sel.delete(t.id));render();return}
 if(b.id==='selTudo'){filtrados().forEach(t=>sel.add(t.id));render();return}
 if(b.id==='limpa'){sel.clear();render();return}
 if(b.id==='perda'){perda();return}
 if(b.id==='cobrar'){const n=sel.size;tira([...sel],`${n} título${n>1?'s':''} liberado${n>1?'s':''}. A Jana pode cobrar como estão.`,'cobrar');return}
 if(b.id==='pedir'){const n=sel.size;sel.clear();render();toast(`${n} título${n>1?'s':''} mandado${n>1?'s':''} ao dono, nas decisões dele.`);return}
 if(b.id==='csv'){toast('No sistema, baixa a planilha com os selecionados.');return}
 if(b.id==='ant'){pag--;render();scrollTo(0,0);return}
 if(b.id==='prox'){pag++;render();scrollTo(0,0);return}
 if(b.tagName==='TR'&&d.tr&&!e.target.closest('input,button')){const t=T.find(x=>x.id===+d.tr);cur=filtrados().slice(pag*POR,pag*POR+POR).indexOf(t);render();gaveta(t)}});
on('keydown',e=>{if(e.key==='Escape'){$('#modal').hidden=true;$('#dw').hidden=true}});
/* teclado para quem trabalha a fila: J/K anda, X marca, Enter abre, / busca, ? atalhos */
function ajuda(){$('#modal').innerHTML=`<section role="dialog" aria-modal="true" aria-labelledby="aT"><h2 id="aT">Atalhos</h2><div class="atalhos">
 <span><span class="kbd">J</span> <span class="kbd">K</span></span><span>Próximo e anterior (na lista e dentro da gaveta)</span>
 <span><span class="kbd">X</span></span><span>Marca ou desmarca o título</span>
 <span><span class="kbd">Shift</span> + clique</span><span>Marca todos entre o último marcado e este</span>
 <span><span class="kbd">Enter</span></span><span>Abre o título</span>
 <span><span class="kbd">/</span></span><span>Vai para a busca</span>
 <span><span class="kbd">Esc</span></span><span>Fecha a gaveta ou esta janela</span></div>
 <div style="display:flex;justify-content:flex-end"><button class="btn p" id="aOk">Entendi</button></div></section>`;$('#modal').hidden=false;$('#aOk').focus();$('#aOk').onclick=()=>{$('#modal').hidden=true}}
on('keydown',e=>{
 const el=e.target;if(e.ctrlKey||e.metaKey||e.altKey)return;
 if((el.tagName==='INPUT'&&el.type!=='checkbox')||el.tagName==='TEXTAREA'||el.tagName==='SELECT')return;
 if(!$('#modal').hidden)return;
 const k=e.key.toLowerCase();
 if(!$('#dw').hidden){if(k==='j'){$('#dwProx')?.click()}else if(k==='k'){$('#dwAnt')?.click()}return}
 const pg=filtrados().slice(pag*POR,pag*POR+POR);
 if(k==='j'||k==='k'){e.preventDefault();cur=k==='j'?Math.min(pg.length-1,cur+1):Math.max(0,cur-1);render();root.querySelector('tr.cur')?.scrollIntoView({block:'nearest'});return}
 if(k==='x'&&pg[cur]){const id=pg[cur].id;sel.has(id)?sel.delete(id):sel.add(id);ultSel=id;render();return}
 if(e.key==='Enter'&&el.tagName!=='BUTTON'&&pg[cur]){gaveta(pg[cur]);return}
 if(e.key==='/'){e.preventDefault();$('#busca').focus();return}
 if(e.key==='?'){ajuda()}});
$('#busca').oninput=e=>{busca=e.target.value.trim();pag=0;render()};
$('#ordem').onchange=e=>{ordem=e.target.value;render()};
$('#agrupar').onchange=e=>{agrupar=e.target.checked;pag=0;render()};
const verComo=p=>{papel=p;sel.clear();$('#vDono').setAttribute('aria-pressed',p==='dono');$('#vFin').setAttribute('aria-pressed',p!=='dono');render()};
$('#vDono').onclick=()=>verComo('dono');$('#vFin').onclick=()=>verComo('fin');
render();

  }

  function FinConferirPage() {
    const ref = React.useRef(null);
    React.useEffect(() => {
      const ac = new AbortController();
      ref.current.innerHTML = MARKUP;
      iniciar(ref.current, ac.signal);
      return () => ac.abort();
    }, []);
    return (
      <div className="os-page fin-root" data-screen-label="Financeiro · A conferir">
        <div className="os-page-h fin-hero">
          <div className="os-page-h-l">
            <h1>Financeiro <span className="fin-hero-title-sub">· A conferir</span></h1>
            <p>Dezembro 2026 · ROTA LIVRE · títulos que a Jana não cobra até alguém resolver</p>
          </div>
        </div>
        {window.PageHeaderNav && <window.PageHeaderNav route={window.__route || "fin-conferir"} />}
        <div className="fcf-root" ref={ref} />
      </div>);
  }

  window.FinConferirPage = FinConferirPage;
})();
