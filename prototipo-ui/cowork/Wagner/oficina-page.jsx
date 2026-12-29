// oficina-page.jsx — Oficina Auto (vertical de reparo mecânico) no shell unificado.
// Redesign do módulo inteiro (2026-12-22, pedido [W]): cabeçalho e abas FIXOS em todas as telas.
//
//   Pátio · Ordens de serviço · Aprovações · Agenda · Veículos · Revisões   (+ OS, Nova OS, ficha e cadastro de veículo)
//
// Este arquivo: dados de exemplo, estado do módulo, moldura (cabeçalho + abas) e as listas.
// oficina-os-page.jsx: o detalhe da OS (gaveta, tela cheia e fila). oficina-forms.jsx: formulários e editores.
// CSS em oficina-page.css (bloco "Módulo") e oficina-os-page.css. Expõe window.OficinaPage (peças e ações em .partes).
(() => {
const { useState, useMemo, useEffect, useRef } = React;

const Ico = {
  car:    (p) => <svg width={p.size||12} height={p.size||12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M5 17h14M3 13l2-5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2l2 5"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/></svg>,
  gauge:  (p) => <svg width={p.size||12} height={p.size||12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><circle cx="12" cy="13" r="8"/><path d="M12 13l4-3"/><path d="M12 5V3"/></svg>,
  wrench: (p) => <svg width={p.size||12} height={p.size||12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M14.7 6.3a4 4 0 0 0 5.4 5.4L21 12l-9 9-2-2 9-9-1.7-1.7a4 4 0 0 0-5.4-5.4L13 5l-9 9 2 2 9-9-.3-.7Z"/></svg>,
  box:    (p) => <svg width={p.size||12} height={p.size||12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M3 7l9-4 9 4-9 4-9-4Z"/><path d="M3 7v10l9 4 9-4V7"/><path d="M12 11v10"/></svg>,
  clock:  (p) => <svg width={p.size||12} height={p.size||12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>,
  check:  (p) => <svg width={p.size||12} height={p.size||12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round"><path d="M5 13l4 4 10-10"/></svg>,
  x:      (p) => <svg width={p.size||14} height={p.size||14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M6 6l12 12M6 18L18 6"/></svg>,
  plus:   (p) => <svg width={p.size||12} height={p.size||12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M12 5v14M5 12h14"/></svg>,
  grid:   (p) => <svg width={p.size||12} height={p.size||12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>,
  list:   (p) => <svg width={p.size||12} height={p.size||12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/></svg>,
  print:  (p) => <svg width={p.size||12} height={p.size||12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="9" rx="2"/><path d="M6 14h12v7H6z"/></svg>,
  camera: (p) => <svg width={p.size||12} height={p.size||12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M3 8h4l2-3h6l2 3h4v11H3z"/><circle cx="12" cy="13" r="3.5"/></svg>,
  alert:  (p) => <svg width={p.size||12} height={p.size||12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M12 3l10 18H2L12 3Z"/><path d="M12 10v5"/><circle cx="12" cy="18" r="0.5" fill="currentColor"/></svg>,
  msg:    (p) => <svg width={p.size||12} height={p.size||12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M21 15a2 2 0 0 1-2 2H8l-5 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v10Z"/></svg>,
  file:   (p) => <svg width={p.size||12} height={p.size||12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9l-6-6Z"/><path d="M14 3v6h6"/></svg>,
  sliders:(p) => <svg width={p.size||12} height={p.size||12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><line x1="4" y1="8" x2="20" y2="8"/><line x1="4" y1="16" x2="20" y2="16"/><circle cx="9" cy="8" r="2"/><circle cx="15" cy="16" r="2"/></svg>,
};

const RECURSOS = [
  { id: "box1",  label: "Box 1",      kind: "Box",      cls: "box" },
  { id: "box2",  label: "Box 2",      kind: "Box",      cls: "box" },
  { id: "box3",  label: "Box 3",      kind: "Box",      cls: "box" },
  { id: "elev1", label: "Elevador 1", curto: "Elev. 1", kind: "Elevador", cls: "elev" },
  { id: "elev2", label: "Elevador 2", curto: "Elev. 2", kind: "Elevador", cls: "elev" },
];

// US-AUTO-008 — peças marcadas como compatíveis (marca/modelo em texto). `serve` casa pelo começo do veículo.
const PECAS_COMPAT = [
  { id: "p1", nome: "Pastilha de freio dianteira", preco: 189.9, estoque: 4, serve: ["Honda Civic", "Toyota Corolla"] },
  { id: "p2", nome: "Filtro de óleo",               preco: 38.5,  estoque: 12, serve: ["Honda"] },
  { id: "p3", nome: "Kit correia dentada",          preco: 412.0, estoque: 0, serve: ["VW Gol", "VW Saveiro"] },
  { id: "p4", nome: "Amortecedor dianteiro",        preco: 298.0, estoque: 2, serve: ["VW Gol", "Fiat Strada"] },
];

const MECANICOS = [
  { id: "m1", nome: "João Lima",    ini: "JL" },
  { id: "m2", nome: "Pedro Souza",  ini: "PS" },
  { id: "m3", nome: "Carlos Rocha", ini: "CR" },
  { id: "m4", nome: "Diego Alves",  ini: "DA" },
];


// 6 etapas, as mesmas do fluxo em produção: esperar o CLIENTE e esperar a PEÇA são coisas diferentes.
const STAGES = [
  { id: "recepcao",    label: "Recepção",             curto: "Recepção",    dot: "slate"   },
  { id: "diagnostico", label: "Diagnóstico",          curto: "Diagnóstico", dot: "indigo"  },
  { id: "aprovacao",   label: "Aguardando aprovação", curto: "Aprovação",   dot: "amber"   },
  { id: "pecas",       label: "Aguardando peças",     curto: "Peças",       dot: "rose"    },
  { id: "execucao",    label: "Em execução",          curto: "Execução",    dot: "emerald" },
  { id: "pronto",      label: "Pronto para retirar",  curto: "Pronto",      dot: "green"   },
];
const ENTREGUE = { id: "entregue", label: "Entregue", curto: "Entregue", dot: "slate" };

// `atraso` em dias. `espera` = há quantos dias a OS está parada nesta etapa.
const OS_LIST = [
  { id: "8822", stage: "recepcao",    plate: "FZJ-4F12", veh: "VW Saveiro 2021",         km: "62.140",  client: "Frota Boa Esperança", symptom: "Revisão de 60.000 km e troca de óleo",        recurso: null,    mech: null, deadline: "Amanhã 12h", aberta: "22/12 09:02", espera: 0 },
  { id: "8821", stage: "recepcao",    plate: "RBA-2H78", veh: "Honda Civic 2019",        km: "84.220",  client: "Marcos Aleixo",       symptom: "Barulho nas rodas dianteiras em curva",        recurso: "box3",  mech: "m1", deadline: "Hoje 17h",   aberta: "22/12 08:14", espera: 0 },
  { id: "8819", stage: "diagnostico", plate: "QXM-1B33", veh: "Fiat Strada 2022",        km: "31.580",  client: "Construtora Lince",   symptom: "Luz de injeção acende e apaga",                recurso: "elev1", mech: "m2", deadline: "Hoje 18h",   aberta: "21/12 14:20", espera: 1, urgent: true },
  { id: "8815", stage: "diagnostico", plate: "GHS-8E22", veh: "Ford Ka 2018",            km: "108.900", client: "Larissa Nunes",       symptom: "Embreagem patinando em rampa",                 recurso: "box2",  mech: "m4", deadline: "Ontem 15h",  aberta: "19/12 10:05", espera: 2, atraso: 1 },
  { id: "8812", stage: "aprovacao",   plate: "MLK-6J40", veh: "VW Constellation 24.280", km: "412.300", client: "Transportes Serrana", symptom: "Vazamento no cilindro hidráulico da báscula",  recurso: null,    mech: "m3", deadline: "Qua 12h",    aberta: "18/12 07:40", espera: 3, enviadoEm: "19/12 11:20" },
  { id: "8807", stage: "aprovacao",   plate: "MNT-3T55", veh: "Renault Sandero 2017",    km: "134.500", client: "Eduardo Pessoa",      symptom: "Suspensão dianteira completa",                 recurso: null,    mech: "m3", deadline: "Qua 17h",    aberta: "21/12 09:30", espera: 0, enviadoEm: "22/12 08:30" },
  { id: "8810", stage: "pecas",       plate: "OWD-5R09", veh: "Toyota Hilux 2020",       km: "97.300",  client: "Agropecuária Vale",   symptom: "Troca de pastilhas e disco dianteiro",         recurso: "box2",  mech: "m1", deadline: "Amanhã 14h", aberta: "18/12 13:10", espera: 2, pecas: "caminho", pecasTxt: "Disco dianteiro chega amanhã cedo" },
  { id: "8804", stage: "pecas",       plate: "KKQ-7H44", veh: "Chevrolet Onix 2023",     km: "18.650",  client: "Marina Tavares",      symptom: "Filtro de combustível e velas",                recurso: "box3",  mech: "m2", deadline: "20/12",      aberta: "17/12 16:00", espera: 1, atraso: 2, pecas: "balcao", pecasTxt: "Peças no balcão, pode começar" },
  { id: "8801", stage: "execucao",    plate: "PLT-2C18", veh: "Hyundai HB20 2019",       km: "76.400",  client: "Roberto Coelho",      symptom: "Substituição da correia dentada",              recurso: "elev2", mech: "m1", deadline: "Hoje 19h",   aberta: "20/12 08:14", espera: 1, urgent: true },
  { id: "8799", stage: "execucao",    plate: "BCY-9G07", veh: "Jeep Renegade 2021",      km: "42.110",  client: "Patrícia Lemos",      symptom: "Alinhamento, balanceamento e dois pneus",      recurso: "box1",  mech: "m3", deadline: "Hoje 18h",   aberta: "21/12 11:00", espera: 0 },
  { id: "8795", stage: "execucao",    plate: "ZTH-6L91", veh: "VW Gol 2016",             km: "162.800", client: "Auto Escola Norte",   symptom: "Junta do cabeçote",                            recurso: "elev1", mech: "m4", deadline: "Qua 12h",    aberta: "16/12 09:45", espera: 3 },
  { id: "8788", stage: "pronto",      plate: "VRP-5K27", veh: "Nissan Versa 2020",       km: "55.300",  client: "Helena Bastos",       symptom: "Revisão de 50.000 km",                         recurso: null,    mech: "m2", deadline: "21/12",      aberta: "17/12 08:20", espera: 1, finishedAt: "21/12 17:42", paid: false },
  { id: "8786", stage: "pronto",      plate: "WBL-3D88", veh: "Fiat Mobi 2019",          km: "89.100",  client: "Tiago Ramires",       symptom: "Bateria e alternador",                         recurso: null,    mech: "m1", deadline: "20/12",      aberta: "16/12 15:30", espera: 2, finishedAt: "20/12 16:10", paid: true },
  { id: "8779", stage: "entregue",    plate: "OWD-5R09", veh: "Toyota Hilux 2020",       km: "95.800",  client: "Agropecuária Vale",   symptom: "Troca de óleo e filtros",                      recurso: null,    mech: "m2", deadline: "12/12", aberta: "11/12 08:00", espera: 0, entregueEm: "12/12 17:05", paid: true },
  { id: "8771", stage: "entregue",    plate: "MLK-6J40", veh: "VW Constellation 24.280", km: "405.900", client: "Transportes Serrana", symptom: "Regulagem de freio e troca de lonas",          recurso: null,    mech: "m3", deadline: "05/12", aberta: "02/12 07:30", espera: 0, entregueEm: "05/12 11:40", paid: true },
  { id: "8764", stage: "entregue",    plate: "BCY-9G07", veh: "Jeep Renegade 2021",      km: "41.200",  client: "Patrícia Lemos",      symptom: "Troca da bateria",                             recurso: null,    mech: "m1", deadline: "28/11", aberta: "27/11 14:10", espera: 0, entregueEm: "28/11 10:15", paid: true },
];

const pc = (id, nome, qty, unit, extra) => ({ id, tipo: "peca", nome, qty, unit, stat: "ok", done: false, ...extra });
const mo = (id, nome, qty, unit, extra) => ({ id, tipo: "mao_obra", nome, qty, unit, stat: "ok", done: false, ...extra });
const feito = { done: true };
const ITENS = {
  "8819": [mo("1", "Leitura de falhas com scanner", 1, 180)],
  "8812": [pc("1", "Kit de reparo do cilindro hidráulico", 1, 1480), pc("2", "Óleo hidráulico 68 (litro)", 40, 24), mo("3", "Desmontar, vedar e montar cilindro", 8, 160)],
  "8807": [pc("1", "Amortecedor dianteiro", 2, 298), pc("2", "Bandeja lado esquerdo e direito", 2, 240), pc("3", "Pivô", 2, 95), mo("4", "Troca da suspensão dianteira", 4, 130)],
  "8810": [pc("1", "Disco de freio dianteiro", 2, 280, { stat: "warn" }), pc("2", "Pastilha de freio dianteira", 1, 189.9), pc("3", "Fluido de freio DOT 4", 1, 45), mo("4", "Troca de disco, pastilha e sangria", 2, 220)],
  "8804": [pc("1", "Filtro de combustível", 1, 62), pc("2", "Vela de ignição", 4, 48), mo("3", "Troca de filtro e velas", 1, 180)],
  "8801": [pc("1", "Kit correia dentada", 1, 412, feito), pc("2", "Bomba d'água", 1, 220, feito), mo("3", "Troca de correia e bomba d'água", 1, 320)],
  "8799": [pc("1", "Pneu 215/65 R16", 2, 489, feito), mo("2", "Alinhamento e balanceamento", 1, 202)],
  "8795": [pc("1", "Junta do cabeçote", 1, 240, feito), { id: "2", tipo: "terceiro", nome: "Retífica do cabeçote", qty: 1, unit: 560, stat: "ok", done: false }, mo("3", "Desmontagem e montagem do motor", 7, 120)],
  "8788": [pc("1", "Filtro de óleo", 1, 38.5, feito), pc("2", "Óleo 5W30 (litro)", 4, 45, feito), mo("3", "Revisão de 50.000 km", 1, 561.5, feito)],
  "8786": [pc("1", "Bateria 60 Ah", 1, 480, feito), pc("2", "Regulador do alternador", 1, 260, feito), mo("3", "Teste e troca", 1, 280, feito)],
  "8779": [pc("1", "Óleo e filtros", 1, 390, feito), mo("2", "Troca de óleo", 1, 120, feito)],
  "8771": [pc("1", "Jogo de lonas de freio", 2, 680, feito), mo("2", "Regulagem de freio", 5, 160, feito)],
  "8764": [pc("1", "Bateria 70 Ah", 1, 620, feito), mo("2", "Instalação", 1, 60, feito)],
};
const VISTORIA = {
  "8812": [
    { id: "d1", sistema: "Cilindro hidráulico da báscula", status: "bad",  obs: "vazando na haste, precisa de reparo", valor: 3720 },
    { id: "d2", sistema: "Mangueiras hidráulicas",         status: "warn", obs: "ressecadas, trocar na próxima parada", valor: 0 },
    { id: "d3", sistema: "Freios",                         status: "ok",   obs: "lonas trocadas em dezembro", valor: 0 },
    { id: "d4", sistema: "Pneus",                          status: "ok",   obs: "sulco dentro do limite", valor: 0 },
    { id: "d5", sistema: "Suspensão",                      status: "ok",   obs: "sem folga", valor: 0 },
  ],
  "8801": [
    { id: "d1", sistema: "Motor, óleo e filtro",      status: "ok",   obs: "nível certo, faltam 4.500 km", valor: 0 },
    { id: "d2", sistema: "Pastilhas dianteiras",      status: "warn", obs: "3 mm, vida útil de 60%", valor: 145 },
    { id: "d3", sistema: "Correia dentada",           status: "bad",  obs: "trincada, troca imediata", valor: 952 },
    { id: "d4", sistema: "Bateria e parte elétrica",  status: "ok",   obs: "12,4 V, saúde de 78%", valor: 0 },
    { id: "d5", sistema: "Pneus traseiros",           status: "warn", obs: "desgaste de 70%, trocar em 5.000 km", valor: 0 },
  ],
};

// Cadastro de veículos. `prox` = próxima revisão (km e data); `falta` = km que faltam (negativo = passou).
const VEICULOS = [
  { plate: "MLK-6J40", plate2: "MLK-7A12", marca: "Volkswagen", modelo: "Constellation 24.280", ano: "2014", cor: "Branco",   km: "412.300", client: "Transportes Serrana", fone: "(48) 90000-0112", motor: "MAN D08 6.9", comb: "Diesel S10", chassi: "9BW••••••••••4410", ult: "22/12/2026", prox: "415.000 km", proxData: "10/01/2027", falta: 2700 },
  { plate: "OWD-5R09", marca: "Toyota",    modelo: "Hilux",    ano: "2020", cor: "Prata",    km: "97.300",  client: "Agropecuária Vale",   fone: "(48) 90000-0145", motor: "2.8 turbo", comb: "Diesel S10", ult: "22/12/2026", prox: "105.000 km", proxData: "12/03/2027", falta: 7700 },
  { plate: "RBA-2H78", marca: "Honda",     modelo: "Civic",    ano: "2019", cor: "Cinza",    km: "84.220",  client: "Marcos Aleixo",       fone: "(48) 90000-0101", motor: "2.0", comb: "Flex", ult: "22/12/2026", prox: "85.000 km", proxData: "05/01/2027", falta: 780 },
  { plate: "FZJ-4F12", marca: "Volkswagen",modelo: "Saveiro",  ano: "2021", cor: "Branco",   km: "62.140",  client: "Frota Boa Esperança", fone: "(48) 90000-0177", motor: "1.6", comb: "Flex", ult: "22/12/2026", prox: "60.000 km", proxData: "01/12/2026", falta: -2140 },
  { plate: "QXM-1B33", marca: "Fiat",      modelo: "Strada",   ano: "2022", cor: "Vermelho", km: "31.580",  client: "Construtora Lince",   fone: "(48) 90000-0133", motor: "1.3", comb: "Flex", ult: "22/12/2026", prox: "40.000 km", proxData: "20/05/2027", falta: 8420 },
  { plate: "GHS-8E22", marca: "Ford",      modelo: "Ka",       ano: "2018", cor: "Preto",    km: "108.900", client: "Larissa Nunes",       fone: "(48) 90000-0188", motor: "1.0", comb: "Flex", ult: "19/12/2026", prox: null },
  { plate: "BCY-9G07", marca: "Jeep",      modelo: "Renegade", ano: "2021", cor: "Azul",     km: "42.110",  client: "Patrícia Lemos",      fone: "(48) 90000-0190", motor: "1.8", comb: "Flex", ult: "21/12/2026", prox: "50.000 km", proxData: "15/04/2027", falta: 7890 },
  { plate: "VRP-5K27", marca: "Nissan",    modelo: "Versa",    ano: "2020", cor: "Prata",    km: "55.300",  client: "Helena Bastos",       fone: "(48) 90000-0121", motor: "1.6", comb: "Flex", ult: "21/12/2026", prox: "60.000 km", proxData: "18/06/2027", falta: 4700 },
  { plate: "ZTH-6L91", marca: "Volkswagen",modelo: "Gol",      ano: "2016", cor: "Branco",   km: "162.800", client: "Auto Escola Norte",   fone: "(48) 90000-0166", motor: "1.0", comb: "Flex", ult: "16/12/2026", prox: null },
  { plate: "JTR-4A90", marca: "Mercedes-Benz", modelo: "Atego 2426", ano: "2012", cor: "Vermelho", km: "538.700", client: "Areial Santa Luzia", fone: "(48) 90000-0154", motor: "OM 926", comb: "Diesel S500", ult: "14/09/2026", prox: "540.000 km", proxData: "14/12/2026", falta: 1300 },
  { plate: "PHD-1C25", marca: "Chevrolet", modelo: "S10",      ano: "2019", cor: "Branco",   km: "121.400", client: "Frota Boa Esperança", fone: "(48) 90000-0177", motor: "2.8 turbo", comb: "Diesel S10", ult: "02/10/2026", prox: "120.000 km", proxData: "02/12/2026", falta: -1400 },
];
const nomeVeic = (v) => v.marca + " " + v.modelo + (v.ano ? " " + v.ano : "");

// Agenda: entradas marcadas (tabela oficina_agendamentos já existe em produção).
const DIAS = [
  { id: "d22", sem: "Ter", dia: "22/12", hoje: true }, { id: "d23", sem: "Qua", dia: "23/12" }, { id: "d24", sem: "Qui", dia: "24/12" },
  { id: "d26", sem: "Sáb", dia: "26/12" }, { id: "d28", sem: "Seg", dia: "28/12" },
];
const AGENDA = [
  { id: "a1", dia: "d22", hora: "14:00", plate: "JTR-4A90", motivo: "Revisão de 540.000 km", sit: "confirmado" },
  { id: "a2", dia: "d22", hora: "16:30", plate: "PHD-1C25", motivo: "Revisão vencida e barulho no diferencial", sit: "esperando" },
  { id: "a3", dia: "d23", hora: "08:00", plate: "VRP-5K27", motivo: "Conferir ar-condicionado", sit: "confirmado" },
  { id: "a4", dia: "d23", hora: "10:00", plate: "OWD-5R09", motivo: "Instalar engate", sit: "esperando" },
  { id: "a5", dia: "d28", hora: "08:30", plate: "BCY-9G07", motivo: "Troca de pastilhas", sit: "confirmado" },
];

const recursoOf = (id) => RECURSOS.find(r => r.id === id);
const mechOf    = (id) => MECANICOS.find(m => m.id === id);
const etapaOf   = (id) => STAGES.find(s => s.id === id) || ENTREGUE;
const BRL       = (n) => "R$ " + (n || 0).toLocaleString("pt-BR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const soma      = (its) => (its || []).reduce((s, i) => s + i.qty * i.unit, 0);
const dias      = (n) => n + (n === 1 ? " dia" : " dias");

// UMA linha de prazo por OS: nunca "atrasada" e "vencida há X" ao mesmo tempo.
function prazoDe(os) {
  if (os.stage === "entregue") return { txt: "Entregue " + os.entregueEm, tom: "" };
  if (os.stage === "pronto")   return { txt: os.espera ? "Pronta há " + dias(os.espera) : "Ficou pronta hoje", tom: os.espera > 1 ? "warn" : "" };
  if (os.atraso)               return { txt: "Atrasada " + dias(os.atraso), tom: "neg" };
  if (/^hoje/i.test(os.deadline)) return { txt: os.deadline, tom: "warn" };
  return { txt: os.deadline || "Sem prazo", tom: "" };
}

// Foto de exemplo da vistoria (canvas neutro com legenda).
const fotoCache = {};
function fotoDemo(label, tons) {
  if (fotoCache[label]) return fotoCache[label];
  const c = document.createElement("canvas"); c.width = 480; c.height = 360;
  const g = c.getContext("2d");
  const gr = g.createLinearGradient(0, 0, 480, 360); gr.addColorStop(0, tons[0]); gr.addColorStop(1, tons[1]);
  g.fillStyle = gr; g.fillRect(0, 0, 480, 360);
  g.fillStyle = "rgba(255,255,255,.06)"; for (let i = 0; i < 5; i++) g.fillRect(0, 60 + i * 64, 480, 22);
  return (fotoCache[label] = c.toDataURL("image/jpeg", 0.85));
}

// ── Estado do módulo: um só para todas as abas (trocar de aba não perde nada) ──
const loja = {
  subs: new Set(),
  st: {
    osList: OS_LIST.map(o => ({ ...o, urgent: !!o.urgent, value: BRL(soma(ITENS[o.id])) })),
    osItems: ITENS, osDvi: VISTORIA,
    osPhotos: { "8801": [
      { id: "p1", url: fotoDemo("Correia dentada antes", ["#3d4456", "#1c2029"]), label: "Correia dentada antes", status: "done" },
      { id: "p2", url: fotoDemo("Painel 76.400 km", ["#4a4034", "#251f17"]), label: "Painel 76.400 km", status: "done" },
      { id: "p3", url: fotoDemo("Bomba d'água nova", ["#35434a", "#161e22"]), label: "Bomba d'água nova", status: "done" },
    ] },
    osApproval: { "8812": { status: "pending", sentLabel: "há 3 dias" }, "8807": { status: "pending", sentLabel: "hoje 08:30" } },
    osLog: {}, osMec: {}, veiculos: VEICULOS, agenda: AGENDA, avisados: {},
    osAberta: null, osAba: "servico", agendarPlaca: null, osPagina: "8801", osEditar: null, novaDe: null, veicAberto: "MLK-6J40", veicEditar: null, aviso: null,
  },
};
function mudar(patch) {
  loja.st = { ...loja.st, ...(typeof patch === "function" ? patch(loja.st) : patch) };
  publicar(); loja.subs.forEach(f => f());
}
function publicar() {
  const s = loja.st;
  window.__OFICINA_CTX = { osItems: s.osItems, osDvi: s.osDvi };
  window.OFICINA_REF = { RECURSOS, MECANICOS, STAGES, PECAS_COMPAT, OS_LIST: s.osList, VEICULOS: s.veiculos };
}
publicar();
function useOficina() {
  const [, bater] = useState(0);
  useEffect(() => { const f = () => bater(n => n + 1); loja.subs.add(f); return () => loja.subs.delete(f); }, []);
  return loja.st;
}
const avisar = (msg, kind = "ok") => mudar({ aviso: { msg, kind, t: Date.now() } });
const ir = (rota) => (window.__go || window.__selectRoute || (() => {}))(rota);

const aprovacaoDe = (os, st) => st.osApproval[os.id] || { status: ["pecas", "execucao", "pronto", "entregue"].includes(os.stage) ? "approved" : "none" };
function ctxDe(os, st = loja.st) {
  const its = st.osItems[os.id] || [], dvi = st.osDvi[os.id] || [];
  return { dviCount: dvi.length, dviBad: dvi.filter(d => d.status === "bad").length, itemsCount: its.length, itemsDone: its.filter(i => i.done).length, aprovacao: aprovacaoDe(os, st).status, total: soma(its) };
}
const portaDe = (os) => window.OficinaForms.evalGate(os, ctxDe(os));

const acoes = {
  abrir: (os, parte) => mudar({ osAberta: os.id, osAba: parte || "servico" }),
  fechar: () => mudar({ osAberta: null }),
  tela: (os) => { mudar({ osAberta: null, osPagina: os.id }); ir("oficina-os"); },
  editar: (os) => { mudar({ osAberta: null, osEditar: os.id, novaDe: null }); ir("ofi-nova-os"); },
  nova: (placa) => { mudar({ osAberta: null, osEditar: null, novaDe: placa || null }); ir("ofi-nova-os"); },
  veiculo: (placa) => { mudar({ osAberta: null, veicAberto: placa }); ir("ofi-veiculo"); },
  registrar: (id, ev) => {
    const d = new Date(), hm = String(d.getHours()).padStart(2, "0") + ":" + String(d.getMinutes()).padStart(2, "0");
    mudar(s => ({ osLog: { ...s.osLog, [id]: [...(s.osLog[id] || []), { when: "Hoje " + hm, status: "done", by: "Você", ...ev }] } }));
  },
  mover: (os, etapa) => {
    acoes.registrar(os.id, { what: "Etapa avançada", from: etapaOf(os.stage).label, to: etapaOf(etapa).label });
    mudar(s => ({
      osAberta: etapa === "entregue" ? null : s.osAberta,
      osApproval: etapa === "aprovacao" ? { ...s.osApproval, [os.id]: { status: "pending", sentLabel: "agora" } } : s.osApproval,
      osList: s.osList.map(o => o.id === os.id ? { ...o, stage: etapa, espera: 0, atraso: 0,
        ...(etapa === "aprovacao" ? { enviadoEm: "Hoje" } : {}), ...(etapa === "pecas" ? { pecas: "caminho", pecasTxt: "Separando peças" } : {}),
        ...(etapa === "pronto" ? { finishedAt: "Hoje", paid: false } : {}), ...(etapa === "entregue" ? { entregueEm: "hoje" } : {}) } : o),
    }));
    avisar("OS #" + os.id + " foi para " + etapaOf(etapa).label);
  },
  // Avanço único: arraste, botão do cartão e botão do detalhe passam pela mesma conferência.
  avancar: (os) => {
    const g = portaDe(os);
    if (!g.gate) return;
    if (g.done === g.total) return acoes.mover(os, g.gate.next);
    const f = g.total - g.done;
    acoes.abrir(os);
    avisar((f === 1 ? "Falta 1 item" : "Faltam " + f + " itens") + " para " + g.gate.nextLabel.toLowerCase(), "block");
  },
  aprovacao: (os, que) => {
    const pos = (v) => mudar(s => ({ osApproval: { ...s.osApproval, [os.id]: { ...(s.osApproval[os.id] || {}), ...v } } }));
    if (que === "request")     { pos({ status: "pending", sentLabel: "agora" }); acoes.registrar(os.id, { what: "Orçamento enviado ao cliente" }); avisar("Link de aprovação enviado a " + os.client); }
    if (que === "cobrar")      { mudar(s => ({ avisados: { ...s.avisados, [os.id]: true } })); acoes.registrar(os.id, { what: "Link de aprovação reenviado" }); avisar("Link reenviado a " + os.client); }
    if (que === "sim-approve") { pos({ status: "approved", decidedLabel: "agora" }); acoes.registrar(os.id, { what: "Orçamento aprovado", by: os.client }); avisar(os.client + " aprovou o orçamento"); }
    if (que === "sim-decline") { pos({ status: "declined", decidedLabel: "agora" }); acoes.registrar(os.id, { what: "Orçamento recusado", by: os.client }); avisar(os.client + " recusou o orçamento", "block"); }
    if (que === "reopen")      { pos({ status: "none" }); acoes.registrar(os.id, { what: "Orçamento reaberto para revisão" }); }
  },
  pecasChegaram: (os) => { mudar(s => ({ osList: s.osList.map(o => o.id === os.id ? { ...o, pecas: "balcao", pecasTxt: "Peças no balcão, pode começar" } : o) })); acoes.registrar(os.id, { what: "Peças chegaram" }); avisar("Peças da OS #" + os.id + " no balcão"); },
  receber: (os) => { mudar(s => ({ osList: s.osList.map(o => o.id === os.id ? { ...o, paid: true } : o) })); acoes.registrar(os.id, { what: "Pagamento registrado" }); avisar("Pagamento da OS #" + os.id + " registrado"); },
};

// ── Peças visuais do módulo ──
function Plate({ value }) { return <span className="ofm-placa" translate="no">{value}</span>; }
function Etapa({ id, curto }) { const s = etapaOf(id); return <span className="ofm-etapa"><i className={"prod-col-dot " + s.dot}/>{curto ? s.curto : s.label}</span>; }
function Prazo({ os }) { const p = prazoDe(os); return <span className={"ofm-prazo " + p.tom}>{p.tom === "neg" ? <Ico.alert size={12}/> : <Ico.clock size={12}/>}{p.txt}</span>; }
function Mec({ id }) { const m = mechOf(id); return m ? <span className="ofm-mec"><i aria-hidden="true">{m.ini}</i>{m.nome}</span> : <span className="ofm-mudo">Sem mecânico</span>; }
function Vazio({ titulo, children, acao }) { return <div className="ofm-vazio"><b>{titulo}</b><p>{children}</p>{acao}</div>; }
function Busca({ valor, set, dica, campoRef }) {
  return (
    <div className="ofm-busca">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
      <input ref={campoRef} type="search" value={valor} onChange={e => set(e.target.value)} placeholder={dica} aria-label={dica}/>
      {valor && <button type="button" onClick={() => set("")} aria-label="Limpar busca"><Ico.x size={12}/></button>}
    </div>
  );
}
function Filtros({ opcoes, valor, set, rotulo }) {
  return (
    <div className="ofm-filtros" role="group" aria-label={rotulo}>
      {opcoes.map(o => <button key={o.id} type="button" aria-pressed={valor === o.id} onClick={() => set(o.id)}>{o.label}{o.n != null && <span>{o.n}</span>}</button>)}
    </div>
  );
}
const linhaClique = (fn) => ({ onClick: fn, tabIndex: 0, onKeyDown: (e) => { if (e.key === "Enter" && e.target === e.currentTarget) { e.stopPropagation(); fn(); } } });
const parar = (fn) => (e) => { e.stopPropagation(); fn(); };

// ── Aba 1 · Pátio ──
const ACAO = { recepcao: "Iniciar diagnóstico", diagnostico: "Enviar orçamento", aprovacao: "Reenviar link", pecas: "Iniciar serviço", execucao: "Concluir serviço", pronto: "Entregar" };

// Um traço por item da conferência da etapa; cheio = feito.
function Progresso({ g }) {
  const falta = g.total - g.done, txt = falta ? (falta === 1 ? "Falta 1 item" : "Faltam " + falta + " itens") : "Tudo certo para avançar";
  return <span className={"ofm-progresso" + (falta ? "" : " cheio")} role="img" aria-label={txt} title={txt}>{g.items.map((it, i) => <i key={i} className={i < g.done ? "ok" : ""}/>)}</span>;
}

function Cartao({ os, st, foco, focado, arraste }) {
  const g = portaDe(os), falta = g.total - g.done;
  const box = recursoOf(os.recurso), ap = aprovacaoDe(os, st);
  const total = soma(st.osItems[os.id]);
  const nota =
    os.stage === "aprovacao" ? (ap.status === "approved" ? "Cliente aprovou" : ap.status === "declined" ? "Cliente recusou" : "Enviado " + (ap.sentLabel || "ao cliente")) :
    os.stage === "pecas" ? os.pecasTxt :
    os.stage === "pronto" ? (os.paid ? "Pago" : "A receber " + BRL(total)) : null;
  const notaTom = os.pecas === "balcao" && os.stage === "pecas" || ap.status === "approved" && os.stage === "aprovacao" || os.stage === "pronto" && os.paid ? "pos" : ap.status === "declined" ? "neg" : "";
  const agir = () => os.stage === "aprovacao" && ap.status !== "approved" ? acoes.aprovacao(os, "cobrar") : acoes.avancar(os);
  return (
    <article className={"ofm-cartao" + (focado ? " focado" : "") + (arraste && arraste.id === os.id ? " arrastando" : "")} data-os={os.id} {...linhaClique(() => acoes.abrir(os))}
      aria-label={"OS " + os.id + ", " + os.veh + ", " + os.client}>
      <div className="ofm-cartao-topo"><Plate value={os.plate}/><span className="ofm-num">#{os.id}</span></div>
      <h4>{os.veh}</h4>
      <p className="ofm-servico">{os.symptom}</p>
      <div className="ofm-cartao-quem"><span>{os.client}</span>{foco !== "mecanico" && os.mech && <span className="ofm-ini" title={mechOf(os.mech).nome}>{mechOf(os.mech).ini}</span>}</div>
      {nota && <p className={"ofm-nota " + notaTom}>{nota}</p>}
      <div className="ofm-cartao-meta">
        <Prazo os={os}/>
        {foco !== "box" && box && <span className="ofm-mudo" title={box.label}>{box.curto || box.label}</span>}
      </div>
      <div className="ofm-cartao-pe">
        {foco !== "etapa" ? <Etapa id={os.stage} curto/> : <Progresso g={g}/>}
        <button type="button" className={"os-btn sm " + (falta || os.stage === "aprovacao" && ap.status !== "approved" ? "texto" : "primary")} onClick={parar(agir)}>{os.stage === "aprovacao" && ap.status === "approved" ? "Separar peças" : ACAO[os.stage]}</button>
      </div>
    </article>
  );
}

function Patio({ st }) {
  const ler = (k, d) => { try { return localStorage.getItem("oimpresso.oficina." + k) || d; } catch (e) { return d; } };
  const [foco, setFoco] = useState(() => ler("foco", "etapa"));
  const [modo, setModo] = useState(() => (ler("modo", "quadro") === "fila" ? "fila" : "quadro"));
  const [busca, setBusca] = useState("");
  const [so, setSo] = useState(null);
  const [focado, setFocado] = useState(null);
  const [filaSel, setFilaSel] = useState(null);
  const [arraste, setArraste] = useState(null);
  const [sobre, setSobre] = useState(null);
  const campo = useRef(null);
  useEffect(() => { try { localStorage.setItem("oimpresso.oficina.foco", foco); localStorage.setItem("oimpresso.oficina.modo", modo); } catch (e) {} }, [foco, modo]);

  const abertas = st.osList.filter(o => o.stage !== "entregue");
  const ATENCAO = [
    { id: "atraso",  label: "atrasadas",             tom: "neg",  f: o => !!o.atraso },
    { id: "cliente", label: "esperando o cliente",   tom: "warn", f: o => o.stage === "aprovacao" && aprovacaoDe(o, st).status === "pending" },
    { id: "balcao",  label: "com a peça no balcão",  tom: "pos",  f: o => o.stage === "pecas" && o.pecas === "balcao" },
    { id: "receber", label: "prontas a receber",     tom: "",     f: o => o.stage === "pronto" && !o.paid },
  ];
  const q = busca.trim().toLowerCase();
  const alvo = ATENCAO.find(a => a.id === so);
  const lista = abertas.filter(o => (!alvo || alvo.f(o)) && (!q || [o.plate, o.plate.replace("-", ""), o.veh, o.client, o.symptom, "#" + o.id].some(t => t.toLowerCase().includes(q))));
  const colunas = foco === "box"
    ? [...RECURSOS.map(r => ({ id: r.id, label: r.label, f: o => o.recurso === r.id })), { id: "_", label: "Sem box", f: o => !o.recurso }]
    : foco === "mecanico"
    ? [...MECANICOS.map(m => ({ id: m.id, label: m.nome, f: o => o.mech === m.id })), { id: "_", label: "Sem mecânico", f: o => !o.mech }]
    : STAGES.map(s => ({ id: s.id, label: s.label, dot: s.dot, f: o => o.stage === s.id }));
  const ordem = colunas.flatMap(c => lista.filter(c.f));

  useEffect(() => {
    const tecla = (e) => {
      const el = e.target, escrevendo = /^(input|textarea|select)$/i.test(el.tagName) || el.isContentEditable;
      if (escrevendo || st.osAberta || e.ctrlKey || e.metaKey || e.altKey || (el.closest && el.closest('[role="tablist"]'))) return;
      if (e.key === "/") { e.preventDefault(); campo.current && campo.current.focus(); return; }
      const passo = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[e.key];
      if (passo && ordem.length) {
        e.preventDefault();
        const i = ordem.findIndex(o => o.id === focado), prox = ordem[Math.max(0, Math.min(ordem.length - 1, i < 0 ? 0 : i + passo))];
        setFocado(prox.id);
        const c = document.querySelector('.ofm-cartao[data-os="' + prox.id + '"]'); c && c.scrollIntoView({ block: "nearest", inline: "nearest" });
      } else if (e.key === "Enter" && focado && !/^(button|a|article)$/i.test(el.tagName)) { const o = ordem.find(x => x.id === focado); o && acoes.abrir(o); }
    };
    window.addEventListener("keydown", tecla);
    return () => window.removeEventListener("keydown", tecla);
  });

  const pegar = (os) => (e) => {
    const g = portaDe(os);
    setArraste({ id: os.id, de: os.stage, para: g.gate && g.gate.next, falta: g.total - g.done });
    try { e.dataTransfer.effectAllowed = "move"; e.dataTransfer.setData("text/plain", os.id); } catch (_) {}
  };
  const soltar = () => { const a = arraste; setArraste(null); setSobre(null); if (a && sobre === a.para) acoes.avancar(st.osList.find(o => o.id === a.id)); };

  return (
    <>
      <div className="ofm-topo">
      <div className="ofm-atencao" role="group" aria-label="Precisa de atenção agora">
        <span className="ofm-atencao-t">Agora</span>
        {ATENCAO.map(a => { const n = abertas.filter(a.f).length; return (
          <button key={a.id} type="button" className={n ? a.tom : "zero"} disabled={!n} aria-pressed={so === a.id} onClick={() => setSo(so === a.id ? null : a.id)}><b>{n}</b>{a.label}{so === a.id && <Ico.x size={11}/>}</button>
        ); })}
      </div>
      <div className="ofm-barra">
        <Busca valor={busca} set={setBusca} dica="Placa, cliente, serviço ou número" campoRef={campo}/>
        {modo === "quadro" && <label className="ofm-escolha"><span>Colunas por</span>
          <select value={foco} onChange={e => setFoco(e.target.value)}><option value="etapa">Etapa</option><option value="box">Box</option><option value="mecanico">Mecânico</option></select></label>}
        <window.CliSeg options={[{ key: "quadro", label: "Quadro" }, { key: "fila", label: "Fila" }]} value={modo} onChange={setModo}/>
      </div>
      </div>
      {!lista.length ? (
        <Vazio titulo="Nenhuma OS encontrada" acao={<button type="button" className="os-btn ghost" onClick={() => { setBusca(""); setSo(null); }}>Limpar busca e filtro</button>}>Confira a placa ou procure nas entregues, na aba Ordens de serviço.</Vazio>
      ) : modo === "fila" ? (
        <window.OficinaFila.FilaView list={ordem} selectedId={filaSel} setSelectedId={setFilaSel}/>
      ) : (
        <div className="ofm-quadro" style={{ "--cols": colunas.length }}>
          {colunas.map(c => {
            const its = lista.filter(c.f), recebe = arraste && foco === "etapa" && c.id === arraste.para;
            return (
              <section key={c.id} className={"ofm-col" + (recebe ? " recebe" : "") + (recebe && sobre === c.id ? " sobre" : "")} aria-label={c.label}
                onDragOver={recebe ? (e) => { e.preventDefault(); setSobre(c.id); } : undefined} onDragLeave={recebe ? (e) => { if (!e.currentTarget.contains(e.relatedTarget)) setSobre(null); } : undefined} onDrop={recebe ? soltar : undefined}>
                <header>{c.dot && <i className={"prod-col-dot " + c.dot}/>}<h3>{c.label}</h3><span>{its.length}</span></header>
                {recebe && <p className="ofm-solte">{arraste.falta ? (arraste.falta === 1 ? "Falta 1 item, solte para ver" : "Faltam " + arraste.falta + " itens, solte para ver") : "Solte para avançar"}</p>}
                <div className="ofm-col-corpo">
                  {its.map(os => (
                    <div key={os.id} draggable={foco === "etapa"} onDragStart={foco === "etapa" ? pegar(os) : undefined} onDragEnd={() => { setArraste(null); setSobre(null); }}>
                      <Cartao os={os} st={st} foco={foco} focado={focado === os.id} arraste={arraste}/>
                    </div>
                  ))}
                  {!its.length && !recebe && <p className="ofm-col-vazia">Nenhuma OS</p>}
                </div>
              </section>
            );
          })}
        </div>
      )}
    </>
  );
}

// ── Aba 2 · Ordens de serviço (todas, inclusive as entregues) ──
function Ordens({ st }) {
  const [sit, setSit] = useState("abertas");
  const [busca, setBusca] = useState("");
  const [mec, setMec] = useState("");
  const SITS = [
    { id: "abertas",   label: "Abertas",   f: o => o.stage !== "entregue" },
    { id: "atrasadas", label: "Atrasadas", f: o => !!o.atraso },
    { id: "receber",   label: "A receber", f: o => o.stage === "pronto" && !o.paid },
    { id: "entregues", label: "Entregues", f: o => o.stage === "entregue" },
    { id: "todas",     label: "Todas",     f: () => true },
  ];
  const q = busca.trim().toLowerCase();
  const lista = st.osList.filter(SITS.find(s => s.id === sit).f).filter(o => (!mec || o.mech === mec) && (!q || [o.plate, o.plate.replace("-", ""), o.veh, o.client, o.symptom, "#" + o.id].some(t => t.toLowerCase().includes(q))));
  const total = lista.reduce((s, o) => s + soma(st.osItems[o.id]), 0);
  return (
    <>
      <div className="ofm-barra">
        <Filtros rotulo="Situação" valor={sit} set={setSit} opcoes={SITS.map(s => ({ ...s, n: st.osList.filter(s.f).length }))}/>
        <Busca valor={busca} set={setBusca} dica="Placa, veículo, cliente ou número"/>
        <label className="ofm-escolha"><span>Mecânico</span><select value={mec} onChange={e => setMec(e.target.value)}><option value="">Todos</option>{MECANICOS.map(m => <option key={m.id} value={m.id}>{m.nome}</option>)}</select></label>
      </div>
      {!lista.length ? <Vazio titulo="Nenhuma OS nesta situação" acao={<button type="button" className="os-btn ghost" onClick={() => { setSit("todas"); setBusca(""); setMec(""); }}>Ver todas</button>}>Mude a situação ou limpe a busca.</Vazio> : (
        <div className="ofm-tabela-caixa"><table className="ofm-tabela">
          <thead><tr><th>OS</th><th>Veículo</th><th>Serviço</th><th>Cliente</th><th>Etapa</th><th>Prazo</th><th>Mecânico</th><th className="num">Total</th></tr></thead>
          <tbody>{lista.map(o => (
            <tr key={o.id} {...linhaClique(() => acoes.abrir(o))}>
              <td className="c-num"><span className="ofm-num">#{o.id}</span></td>
              <td className="c-tit"><Plate value={o.plate}/><b>{o.veh}</b></td>
              <td className="c-lin" title={o.symptom}>{o.symptom}</td>
              <td className="c-lin" title={o.client}>{o.client}</td>
              <td className="c-etq"><Etapa id={o.stage}/></td>
              <td className="c-etq"><Prazo os={o}/></td>
              <td className="c-off"><Mec id={o.mech}/></td>
              <td className="num">{soma(st.osItems[o.id]) ? BRL(soma(st.osItems[o.id])) : <span className="ofm-mudo">a orçar</span>}</td>
            </tr>
          ))}</tbody>
          <tfoot><tr><td colSpan="7">{lista.length} {lista.length === 1 ? "ordem" : "ordens"}</td><td className="num">{BRL(total)}</td></tr></tfoot>
        </table></div>
      )}
    </>
  );
}

// ── Aba 3 · Aprovações (orçamentos que dependem do cliente) ──
function Aprovacoes({ st }) {
  const linhas = st.osList.filter(o => o.stage === "aprovacao" || st.osApproval[o.id] && st.osApproval[o.id].status !== "none" && o.stage === "diagnostico").sort((a, b) => b.espera - a.espera);
  const enviar = st.osList.filter(o => o.stage === "diagnostico" && !st.osApproval[o.id]);
  const parado = linhas.filter(o => aprovacaoDe(o, st).status === "pending").reduce((s, o) => s + soma(st.osItems[o.id]), 0);
  return (
    <>
      {linhas.length ? <div className="ofm-destaque"><b>{BRL(parado)}</b><p>em orçamentos esperando resposta. O serviço só começa depois que o cliente aprova pelo link.</p></div> : <p className="ofm-frase">Nenhum orçamento esperando resposta.</p>}
      {!!linhas.length && <ul className="ofm-lista">{linhas.map(o => {
        const ap = aprovacaoDe(o, st);
        return (
          <li key={o.id}>
            <button type="button" className="ofm-lista-corpo" onClick={() => acoes.abrir(o)}>
              <Plate value={o.plate}/>
              <span className="tit"><b>{o.veh}</b><small>{o.symptom}</small></span>
              <span className="det">{o.client}<small>OS #{o.id}</small></span>
              <span className={"sit " + (ap.status === "approved" ? "pos" : ap.status === "declined" ? "neg" : o.espera > 1 ? "warn" : "")}>{ap.status === "approved" ? "Aprovado" : ap.status === "declined" ? "Recusado" : o.espera ? "Esperando há " + dias(o.espera) : "Enviado hoje"}{st.avisados[o.id] && ap.status === "pending" && <small>link reenviado agora</small>}</span>
              <span className="val">{BRL(soma(st.osItems[o.id]))}</span>
            </button>
            <div className="ofm-lista-acoes">
              {ap.status === "approved" ? <button type="button" className="os-btn primary" onClick={() => acoes.avancar(o)}>Separar peças</button>
                : ap.status === "declined" ? <button type="button" className="os-btn ghost" onClick={() => { acoes.aprovacao(o, "reopen"); acoes.abrir(o); }}>Rever orçamento</button>
                : <><button type="button" className="os-btn texto" onClick={() => acoes.abrir(o, "cobranca")}>Registrar resposta</button><button type="button" className="os-btn ghost" disabled={!!st.avisados[o.id]} onClick={() => acoes.aprovacao(o, "cobrar")}>Reenviar link</button></>}
            </div>
          </li>
        );
      })}</ul>}
      <h2 className="ofm-sub">Ainda sem orçamento enviado</h2>
      {enviar.length ? <ul className="ofm-lista">{enviar.map(o => { const g = portaDe(o), f = g.total - g.done; return (
        <li key={o.id}>
          <button type="button" className="ofm-lista-corpo" onClick={() => acoes.abrir(o)}>
            <Plate value={o.plate}/><span className="tit"><b>{o.veh}</b><small>{o.symptom}</small></span><span className="det">{o.client}<small>OS #{o.id}</small></span>
            <span className="sit">{f ? (f === 1 ? "Falta 1 item" : "Faltam " + f + " itens") : "Pronto para enviar"}</span><span className="val">{soma(st.osItems[o.id]) ? BRL(soma(st.osItems[o.id])) : "a orçar"}</span>
          </button>
          <div className="ofm-lista-acoes"><button type="button" className="os-btn ghost" onClick={() => acoes.avancar(o)}>{f ? "Completar diagnóstico" : "Enviar orçamento"}</button></div>
        </li>); })}</ul> : <p className="ofm-frase">Nenhum veículo em diagnóstico.</p>}
    </>
  );
}

// ── Aba 4 · Agenda ──
function Agenda({ st }) {
  const [dia, setDia] = useState("d22");
  const [novo, setNovo] = useState(() => st.agendarPlaca ? { plate: st.agendarPlaca, hora: "08:00", motivo: "Revisão" } : null);
  useEffect(() => { if (st.agendarPlaca) mudar({ agendarPlaca: null }); }, []);
  const doDia = st.agenda.filter(a => a.dia === dia).sort((a, b) => a.hora.localeCompare(b.hora));
  const d = DIAS.find(x => x.id === dia);
  const placaOk = novo && st.veiculos.some(v => v.plate === novo.plate);
  return (
    <div className="ofm-agenda">
      <div className="ofm-dias" role="group" aria-label="Dia">
        {DIAS.map(x => { const n = st.agenda.filter(a => a.dia === x.id).length; return (
          <button key={x.id} type="button" aria-pressed={dia === x.id} onClick={() => setDia(x.id)}><small>{x.hoje ? "Hoje" : x.sem}</small><b>{x.dia}</b><span>{n ? n + (n === 1 ? " veículo" : " veículos") : "livre"}</span></button>
        ); })}
      </div>
      <section>
        <div className="ofm-sub-linha"><h2 className="ofm-sub">{d.hoje ? "Chegam hoje" : "Chegam em " + d.dia}</h2><button type="button" className="os-btn ghost" onClick={() => setNovo({ plate: "", hora: "08:00", motivo: "" })}><Ico.plus size={12}/>Marcar entrada</button></div>
        {novo && (
          <form className="ofm-marcar" onSubmit={e => { e.preventDefault(); if (!placaOk) return; mudar(s => ({ agenda: [...s.agenda, { ...novo, id: "a" + Date.now(), dia, sit: "esperando", motivo: novo.motivo || "Avaliação" }] })); setNovo(null); avisar("Entrada marcada para " + d.dia + " às " + novo.hora); }}>
            <label><span>Veículo</span><select autoFocus value={novo.plate} onChange={e => setNovo({ ...novo, plate: e.target.value })}><option value="">Escolha</option>{st.veiculos.map(v => <option key={v.plate} value={v.plate}>{v.plate} · {nomeVeic(v)}</option>)}</select></label>
            <label className="curto"><span>Hora</span><input type="time" value={novo.hora} onChange={e => setNovo({ ...novo, hora: e.target.value })}/></label>
            <label className="longo"><span>Motivo</span><input value={novo.motivo} onChange={e => setNovo({ ...novo, motivo: e.target.value })} placeholder="Revisão, barulho, troca de peça"/></label>
            <button type="submit" className="os-btn primary" disabled={!placaOk}>Marcar</button><button type="button" className="os-btn ghost" onClick={() => setNovo(null)}>Cancelar</button>
          </form>
        )}
        {doDia.length ? <ul className="ofm-lista">{doDia.map(a => { const v = st.veiculos.find(x => x.plate === a.plate) || {}; return (
          <li key={a.id}>
            <button type="button" className="ofm-lista-corpo agenda" onClick={() => acoes.veiculo(a.plate)}>
              <span className="hora">{a.hora}</span><Plate value={a.plate}/><span className="tit"><b>{nomeVeic(v)}</b><small>{a.motivo}</small></span><span className="det">{v.client}</span>
              <span className={"sit " + (a.sit === "confirmado" ? "pos" : "")}>{a.sit === "confirmado" ? "Confirmado" : "Esperando confirmação"}</span>
            </button>
            <div className="ofm-lista-acoes">{d.hoje ? <button type="button" className="os-btn ghost" onClick={() => acoes.nova(a.plate)}>Chegou, abrir OS</button>
              : <button type="button" className="os-btn ghost" disabled={a.sit === "confirmado"} onClick={() => { mudar(s => ({ agenda: s.agenda.map(x => x.id === a.id ? { ...x, sit: "confirmado" } : x) })); avisar("Entrada confirmada"); }}>Confirmar</button>}</div>
          </li>); })}</ul> : <Vazio titulo="Dia livre">Nenhum veículo marcado para {d.dia}.</Vazio>}
      </section>
    </div>
  );
}

// ── Aba 5 · Veículos ──
const revisaoDe = (v) => !v.prox ? null : v.falta < 0 || v.proxData.split("/").reverse().join("") < "20261222" ? "vencida" : v.falta <= 3000 || v.proxData.split("/").reverse().join("") < "20270122" ? "perto" : "ok";
function Veiculos({ st }) {
  const [busca, setBusca] = useState("");
  const [f, setF] = useState("todos");
  const osDe = (v) => st.osList.find(o => o.plate === v.plate && o.stage !== "entregue");
  const FS = [
    { id: "todos", label: "Todos", f: () => true }, { id: "oficina", label: "Na oficina agora", f: v => !!osDe(v) },
    { id: "revisao", label: "Com revisão vencida", f: v => revisaoDe(v) === "vencida" }, { id: "sem", label: "Sem próxima revisão", f: v => !v.prox },
  ];
  const q = busca.trim().toLowerCase();
  const lista = st.veiculos.filter(FS.find(x => x.id === f).f).filter(v => !q || [v.plate, v.plate.replace("-", ""), nomeVeic(v), v.client].some(t => t.toLowerCase().includes(q)));
  return (
    <>
      <div className="ofm-barra">
        <Filtros rotulo="Mostrar" valor={f} set={setF} opcoes={FS.map(x => ({ ...x, n: st.veiculos.filter(x.f).length }))}/>
        <Busca valor={busca} set={setBusca} dica="Placa, modelo ou cliente"/>
        <button type="button" className="os-btn ghost" onClick={() => { mudar({ veicEditar: null }); ir("ofi-veiculo-form"); }}><Ico.plus size={12}/>Novo veículo</button>
      </div>
      {!lista.length ? <Vazio titulo="Nenhum veículo encontrado" acao={<button type="button" className="os-btn ghost" onClick={() => { mudar({ veicEditar: null }); ir("ofi-veiculo-form"); }}>Cadastrar veículo</button>}>Confira a placa ou cadastre um novo.</Vazio> : (
        <div className="ofm-tabela-caixa"><table className="ofm-tabela">
          <thead><tr><th>Placa</th><th>Veículo</th><th>Cliente</th><th className="num">Km</th><th>Última visita</th><th>Próxima revisão</th><th>Agora</th></tr></thead>
          <tbody>{lista.map(v => { const o = osDe(v), r = revisaoDe(v); return (
            <tr key={v.plate} {...linhaClique(() => acoes.veiculo(v.plate))}>
              <td className="c-num"><Plate value={v.plate}/></td>
              <td className="c-tit"><b>{nomeVeic(v)}</b></td>
              <td className="c-lin">{v.client}</td>
              <td className="num c-off">{v.km}</td>
              <td className="c-off">{v.ult}</td>
              <td className="c-etq"><span className={"ofm-prazo " + (r === "vencida" ? "neg" : r === "perto" ? "warn" : "")}>{v.prox || "Não definida"}{r === "vencida" ? " · vencida" : ""}</span></td>
              <td className="c-etq">{o ? <Etapa id={o.stage}/> : <span className="ofm-mudo">Fora da oficina</span>}</td>
            </tr>); })}</tbody>
        </table></div>
      )}
    </>
  );
}

function VeiculoFicha({ st }) {
  const v = st.veiculos.find(x => x.plate === st.veicAberto) || st.veiculos[0];
  const hist = st.osList.filter(o => o.plate === v.plate), aberta = hist.find(o => o.stage !== "entregue"), r = revisaoDe(v);
  const D = ({ k, children }) => <div><dt>{k}</dt><dd>{children || <span className="ofm-mudo">Não informado</span>}</dd></div>;
  return (
    <div className="ofm-doc">
      <div className="ofm-doc-topo"><button type="button" className="ofm-volta" onClick={() => ir("ofi-veiculos")}>Veículos</button>
        <div className="ofm-doc-titulo"><Plate value={v.plate}/><h2>{nomeVeic(v)}</h2>{aberta && <Etapa id={aberta.stage}/>}</div>
        <div className="ofm-doc-acoes"><button type="button" className="os-btn ghost" onClick={() => { mudar({ veicEditar: v.plate }); ir("ofi-veiculo-form"); }}>Editar</button>
          {aberta ? <button type="button" className="os-btn primary" onClick={() => acoes.tela(aberta)}>Ver OS #{aberta.id}</button> : <button type="button" className="os-btn primary" onClick={() => acoes.nova(v.plate)}>Abrir OS</button>}</div>
      </div>
      <div className="ofm-doc-grade">
        <div>
          <h3 className="ofm-sub">Serviços feitos aqui</h3>
          {hist.length ? <ul className="ofm-lista">{hist.map(o => <li key={o.id}><button type="button" className="ofm-lista-corpo hist" onClick={() => acoes.abrir(o)}>
            <span className="tit"><b>{o.symptom}</b><small>OS #{o.id} · aberta em {o.aberta} · {o.km} km</small></span><span className="sit"><Etapa id={o.stage}/></span><span className="val">{soma(st.osItems[o.id]) ? BRL(soma(st.osItems[o.id])) : "a orçar"}</span></button></li>)}</ul>
            : <Vazio titulo="Nenhum serviço ainda">A primeira OS deste veículo aparece aqui.</Vazio>}
        </div>
        <aside>
          <section className="ofm-bloco"><h3>Próxima revisão</h3>{v.prox ? <><p className={"ofm-grande " + (r === "vencida" ? "neg" : "")}>{v.prox}</p><p className="ofm-mudo">ou em {v.proxData}. {v.falta < 0 ? "Passou " + Math.abs(v.falta).toLocaleString("pt-BR") + " km." : "Faltam " + v.falta.toLocaleString("pt-BR") + " km."}</p></> : <p className="ofm-mudo">Defina os quilômetros da próxima revisão ao editar o veículo.</p>}</section>
          <section className="ofm-bloco"><h3>Dono</h3><dl className="ofm-dl"><D k="Cliente">{v.client}</D><D k="Telefone">{v.fone}</D></dl></section>
          <section className="ofm-bloco"><h3>Veículo</h3><dl className="ofm-dl"><D k="Km atual">{v.km}</D><D k="Motor">{v.motor}</D><D k="Combustível">{v.comb}</D><D k="Cor">{v.cor}</D><D k="Chassi">{v.chassi}</D>{v.plate2 && <D k="Segunda placa">{v.plate2}</D>}</dl></section>
        </aside>
      </div>
    </div>
  );
}

// ── Aba 6 · Revisões ──
function Revisoes({ st }) {
  const grupos = [["vencida", "Vencidas"], ["perto", "Vencem nos próximos 30 dias ou 3.000 km"]];
  const naOficina = (v) => st.osList.some(o => o.plate === v.plate && o.stage !== "entregue");
  return (
    <>
      <p className="ofm-frase">Veículos que já passaram por aqui e estão na hora de voltar. A conta usa os quilômetros e a data anotados na última OS.</p>
      {grupos.map(([g, t]) => { const l = st.veiculos.filter(v => revisaoDe(v) === g); return (
        <section key={g}><h2 className="ofm-sub">{t} <span>{l.length}</span></h2>
          <ul className="ofm-lista">{l.map(v => (
            <li key={v.plate}>
              <button type="button" className="ofm-lista-corpo" onClick={() => acoes.veiculo(v.plate)}>
                <Plate value={v.plate}/><span className="tit"><b>{nomeVeic(v)}</b><small>{v.km} km na última visita, em {v.ult}</small></span><span className="det">{v.client}<small>{v.fone}</small></span>
                <span className={"sit " + (g === "vencida" ? "neg" : "warn")}>{v.prox}<small>ou {v.proxData}</small></span>
              </button>
              <div className="ofm-lista-acoes">{naOficina(v) ? <span className="ofm-mudo">Está na oficina</span> : <>
                <button type="button" className="os-btn texto" onClick={() => { mudar({ agendarPlaca: v.plate }); ir("ofi-agenda"); }}>Agendar</button>
                <button type="button" className="os-btn ghost" disabled={!!st.avisados[v.plate]} onClick={() => { mudar(s => ({ avisados: { ...s.avisados, [v.plate]: true } })); avisar("Lembrete enviado a " + v.client); }}>{st.avisados[v.plate] ? "Lembrete enviado" : "Enviar lembrete"}</button></>}</div>
            </li>))}</ul></section>); })}
    </>
  );
}

// ── Moldura: cabeçalho e abas em TODAS as telas do módulo ──
const ABA_DE = { "oficina-os": "ofi-ordens", "ofi-nova-os": "ofi-ordens", "ofi-veiculo": "ofi-veiculos", "ofi-veiculo-form": "ofi-veiculos" };
function OficinaPage({ view = "oficinaauto" }) {
  const st = useOficina();
  const aba = ABA_DE[view] || view;
  useEffect(() => {
    const abrir = (e) => { const o = loja.st.osList.find(x => x.id === (e.detail && e.detail.os_id)); if (o) acoes.abrir(o); };
    const nova = () => acoes.nova();
    const tecla = (e) => {
      if (e.key === "Escape" && loja.st.osAberta) { acoes.fechar(); return; }
      if (/^(input|textarea|select)$/i.test(e.target.tagName) || e.target.isContentEditable || e.ctrlKey || e.metaKey || e.altKey) return;
      if ((e.key === "n" || e.key === "N") && !loja.st.osAberta) { e.preventDefault(); acoes.nova(); }
    };
    window.addEventListener("oimpresso:open-os", abrir); window.addEventListener("oimpresso:nova-os", nova); window.addEventListener("keydown", tecla);
    return () => { window.removeEventListener("oimpresso:open-os", abrir); window.removeEventListener("oimpresso:nova-os", nova); window.removeEventListener("keydown", tecla); };
  }, []);
  useEffect(() => { if (!st.aviso) return; const t = setTimeout(() => mudar({ aviso: null }), 3400); return () => clearTimeout(t); }, [st.aviso]);
  useEffect(() => { mudar({ osAberta: null }); }, [view]);

  const n = (f) => st.osList.filter(f).length;
  const abas = [
    { key: "oficinaauto",    label: "Pátio",             n: n(o => o.stage !== "entregue") },
    { key: "ofi-ordens",     label: "Ordens de serviço" },
    { key: "ofi-aprovacoes", label: "Aprovações",        n: n(o => o.stage === "aprovacao" && aprovacaoDe(o, st).status === "pending") },
    { key: "ofi-agenda",     label: "Agenda",            n: st.agenda.filter(a => a.dia === "d22").length },
    { key: "ofi-veiculos",   label: "Veículos" },
    { key: "ofi-revisoes",   label: "Revisões",          n: st.veiculos.filter(v => revisaoDe(v) === "vencida").length },
  ];
  const F = window.OficinaForms || {}, O = window.OficinaOS || {};
  const aberta = st.osAberta && st.osList.find(o => o.id === st.osAberta);
  const formulario = view === "ofi-nova-os" || view === "ofi-veiculo-form";
  return (
    <div className="oficina-root ofm" data-screen-label="Oficina Auto">
      <window.OiPageHead titulo="Oficina Auto" acoes={<>
        {view === "oficinaauto" && <button type="button" className="os-btn ghost ofm-so-largo" onClick={() => window.OficinaPrint && window.OficinaPrint.printFila(st.osList.filter(o => o.stage !== "entregue"), {})}><Ico.print size={12}/>Imprimir fila</button>}
        {!formulario && <button type="button" className={"os-btn " + (view === "oficina-os" || view === "ofi-veiculo" ? "ghost" : "primary")} onClick={() => acoes.nova()}><Ico.plus size={12}/>Nova OS</button>}
      </>}/>
      <window.OiRotaTabs tabs={abas} ativo={aba} ariaLabel="Áreas da oficina"/>
      <main className={"ofm-corpo v-" + view} key={view}>
        {view === "oficinaauto" && <Patio st={st}/>}
        {view === "ofi-ordens" && <Ordens st={st}/>}
        {view === "ofi-aprovacoes" && <Aprovacoes st={st}/>}
        {view === "ofi-agenda" && <Agenda st={st}/>}
        {view === "ofi-veiculos" && <Veiculos st={st}/>}
        {view === "ofi-revisoes" && <Revisoes st={st}/>}
        {view === "ofi-veiculo" && <VeiculoFicha st={st}/>}
        {view === "ofi-veiculo-form" && F.VeiculoFormulario && <F.VeiculoFormulario inicial={st.veiculos.find(v => v.plate === st.veicEditar)}
          onCancelar={() => ir(st.veicEditar ? "ofi-veiculo" : "ofi-veiculos")}
          onSalvar={(v) => { mudar(s => ({ veiculos: s.veicEditar ? s.veiculos.map(x => x.plate === s.veicEditar ? v : x) : [v, ...s.veiculos], veicAberto: v.plate })); avisar("Veículo " + v.plate + " salvo"); ir("ofi-veiculo"); }}/>}
        {view === "ofi-nova-os" && F.OsFormulario && <F.OsFormulario key={st.osEditar || st.novaDe || "nova"} inicial={st.osList.find(o => o.id === st.osEditar)} placa={st.novaDe}
          onCancelar={() => ir(st.osEditar ? "oficina-os" : "oficinaauto")}
          onSalvar={(o) => { const nova = !st.osEditar; const os = nova ? { ...o, id: String(Math.max(...loja.st.osList.map(x => +x.id)) + 1), stage: "recepcao", aberta: "Hoje", espera: 0, value: "R$ 0,00" } : { ...st.osList.find(x => x.id === st.osEditar), ...o };
            mudar(s => ({ osList: nova ? [os, ...s.osList] : s.osList.map(x => x.id === os.id ? os : x), veiculos: s.veiculos.some(v => v.plate === os.plate) ? s.veiculos.map(v => v.plate === os.plate ? { ...v, km: os.km } : v) : s.veiculos, osPagina: os.id, agenda: nova ? s.agenda.filter(a => !(a.dia === "d22" && a.plate === os.plate)) : s.agenda }));
            avisar(nova ? "OS #" + os.id + " aberta" : "OS #" + os.id + " salva"); ir("oficina-os"); }}/>}
        {view === "oficina-os" && O.Detalhe && <O.Detalhe key={st.osPagina} os={st.osList.find(o => o.id === st.osPagina) || st.osList[0]} st={st} modo="pagina"/>}
      </main>
      {aberta && O.Gaveta && <O.Gaveta os={aberta} st={st}/>}
      <div className="ofm-avisos" role="status" aria-live="polite">{st.aviso && <div className={"ofm-aviso " + st.aviso.kind}>{st.aviso.kind === "ok" ? <Ico.check size={13}/> : <Ico.alert size={13}/>}{st.aviso.msg}</div>}</div>
    </div>
  );
}

OficinaPage.partes = { Ico, Plate, Etapa, Prazo, Mec, Vazio, STAGES, etapaOf, recursoOf, mechOf, prazoDe, BRL, soma, dias, nomeVeic, aprovacaoDe, ctxDe, portaDe, acoes, mudar, avisar, useOficina, ir, fotoDemo };
window.OficinaPage = OficinaPage;
})();
