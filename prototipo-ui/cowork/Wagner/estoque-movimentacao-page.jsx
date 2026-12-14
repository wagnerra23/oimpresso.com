// estoque-movimentacao-page.jsx — aba Movimentação do Estoque (US-ESTOQUE-005, [W] 2026-12-03).
// Porte para o shell da tela "Movimentação de produtos · V3" do [L] (artefato compartilhado pelo
// [F]; original no histórico do git, commit 605d9c7760). Regras dele, sem mudança:
//  · Pendências = a requisição. Nada ali mexe no saldo até alguém com papel de aprovador aprovar.
//  · Ligação do item da nota (vínculo) e conversão de unidade são pendências do responsável; a
//    conversão só aprova depois do vínculo do mesmo item, e é ela que dá entrada no estoque.
//  · Empenhos e reservas tiram do "pode vender", não do saldo (INV-4).
//  · Movimentos = o que já mexeu no saldo. Estorno é sempre no documento de origem.
// Dados de cena traduzidos para os produtos e locais do estoque-data.jsx. Os pedidos que o shell
// lança (ajuste, transferência, diferença de contagem) entram aqui e, aprovados, voltam para as
// abas Ajustes, Transferências e Contagem. Estado mora no EstoquePage (sobrevive à troca de aba).
// IIFE — expõe window.EstMov. Fora do escopo do porte: a calculadora de rolo/peça do original.
(() => {
const { useState, useMemo, useEffect } = React;
const DS = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
const E = () => window.EstData;

const AGORA = "2026-05-08T10:30";
const LOC_EXTRA = { producao: { l: "Produção" }, avariados: { l: "Avariados" } };
const nomeLocal = (k) => ((E().LOCAIS[k] || LOC_EXTRA[k]) || { l: k }).l;
const nf = (n, d) => Number(n).toLocaleString("pt-BR", { minimumFractionDigits: d, maximumFractionDigits: d });
const qtd = (n, un) => n == null ? "—" : nf(n, un === "un" || un === "UN" || un === "RL" ? 0 : 2) + " " + un;
const sinal = (n, un) => (n > 0 ? "+" : n < 0 ? "−" : "") + qtd(Math.abs(n), un);
const dataHora = (s) => { if (!s) return "—"; const d = new Date(s); return d.toLocaleDateString("pt-BR", { day: "2-digit", month: "2-digit" }) + " " + d.toLocaleTimeString("pt-BR", { hour: "2-digit", minute: "2-digit" }); };
const idade = (s) => { const h = Math.round((new Date(AGORA) - new Date(s)) / 36e5); if (h < 1) return "agora"; if (h < 24) return "há " + h + " h"; const d = Math.round(h / 24); return "há " + d + (d === 1 ? " dia" : " dias"); };
const semAcento = (s) => String(s || "").normalize("NFD").replace(/\p{M}/gu, "").toLowerCase();

// ══════════ vocabulário ══════════
// Tipo com os tons do StatusBadge do DS ([W] 2026-12-04: "Tons do DS", não a cor por tipo do [L]).
// Sem "neutral": no tema escuro ele sai cinza-escuro e o tipo some na linha. Regra do tom:
// warning = espera decisão do responsável · info = movimento ou compromisso comum ·
// success = entra no estoque · danger = sai do estoque ou vai para avariados.
const TIPOS = {
  vinculo: ["Vínculo", "warning"], conversao: ["Conversão", "warning"],
  ajuste: ["Ajuste", "info"], transferencia: ["Transferência", "info"], inicial: ["Estoque inicial", "info"], contagem: ["Contagem", "info"],
  requisicao: ["Requisição", "info"], quarentena: ["Avariados", "danger"],
  reserva: ["Reserva", "info"], empenho: ["Empenho", "info"], cliente: ["Do cliente", "info"],
  entrada: ["Entrada", "success"], saida: ["Saída", "danger"], apontamento: ["Apontamento", "danger"], devcompra: ["Devolução de compra", "danger"],
};
const MANUAIS = ["ajuste", "transferencia", "inicial", "contagem"];
const DESTINOS_Q = [["liberar", "Liberar para venda", "Testada e sem defeito: volta ao livre na Matriz."], ["garantia", "Enviar em garantia", "Sai para o fornecedor; volta trocada. Financeiro não muda."], ["descartar", "Descartar", "Sai do estoque com o motivo; vira perda."]];
const SIT = {
  aberta: ["Aberta", "warning"], proposta: ["Proposta", "info"], aprovada: ["Aprovada", "success"], recusada: ["Recusada", "danger"],
  active: ["Ativa", "info"], consumed: ["Baixada", "success"], released: ["Liberada", "neutral"], expired: ["Expirada", "neutral"],
  lancado: ["Lançado", "success"],
};
const PENDENTE = (l) => l.aba === "pend" && (l.situacao === "aberta" || l.situacao === "proposta");
const dSol = (l) => l.solicitado || l.quando;
const dMov = (l) => l.aba === "mov" ? l.quando : l.aba === "pend" ? (l.situacao === "aprovada" && l.aprovador ? l.aprovador.em : null) : (l.situacao === "active" ? null : l.fim || null);
const APROVA = (papel) => E().can(papel, "status"); // aprovar = a mesma permissão que mudava status
const prodDe = (l) => l.prod ? E().acharProd(l.prod) : null;
const unDe = (l) => { const p = prodDe(l); return p ? p.un : ""; };
const nomeMat = (l) => { const p = prodDe(l); return p ? p.nome + (l.itens && l.itens.length > 1 ? " +" + (l.itens.length - 1) : "") : l.material; };
const localTxt = (l) => l.destino && l.tipo !== "quarentena" ? nomeLocal(l.local) + " → " + nomeLocal(l.destino) : nomeLocal(l.local);

// ══════════ dados de cena (fictícios) ══════════
function inicial() {
  const D = E();
  const linhas = [
    { id: "p1", aba: "pend", tipo: "vinculo", quando: "2026-05-07T15:40", origem: "Compra 1042", origemSub: "NF-e 5531/1 · Alfa Mídias", prod: "PROD-200", local: "matriz", qOrig: "2 RL", qEst: null, gerado: "Ana (compras)", situacao: "proposta", conv: "p2",
      nota: { xProd: "LONA 380G BRILHO 3.20X50M", cProd: "LB380-320", cEAN: "SEM GTIN", uCom: "RL", qCom: 2, uTrib: "M2", qTrib: 320, vProd: 2400 },
      proposto: "PROD-200", sugestoes: ["PROD-200", "PROD-201"],
      tl: [["2026-05-07T15:38", "Nota importada pelo XML", "Ana (compras)"], ["2026-05-07T15:40", "Propôs o produto Lona 380gr brilho", "Ana (compras)"]] },
    { id: "p2", aba: "pend", tipo: "conversao", quando: "2026-05-07T15:41", origem: "Compra 1042", origemSub: "NF-e 5531/1 · Alfa Mídias", prod: "PROD-200", local: "matriz", qOrig: "2 RL", unOrig: "RL", qtdOrig: 2, fator: 160, fonte: "largura × comprimento do rolo (3,20 × 50,00 m), igual a qTrib ÷ qCom", qEst: 320, custoTotal: 2400, gerado: "Ana (compras)", situacao: "proposta", depende: "p1",
      tl: [["2026-05-07T15:41", "Fator 1 RL = 160 m² proposto", "Ana (compras)"]] },
    { id: "p3", aba: "pend", tipo: "conversao", quando: "2026-05-06T09:20", origem: "Compra 1045", origemSub: "NF-e 2207/1 · Alfa Mídias", prod: "PROD-022", local: "matriz", qOrig: "25 KG", unOrig: "KG", qtdOrig: 25, fator: null, sugerido: 6.25, fonte: "gramatura 160 g/m² (1 kg = 6,25 m²)", base: "kg → m² pela gramatura", qEst: null, custoTotal: 906.25, gerado: "Ana (compras)", situacao: "aberta",
      tl: [["2026-05-06T09:20", "Nota importada; quilo sem conversão conhecida para este fornecedor", "Sistema"]] },
    { id: "p4", aba: "pend", tipo: "vinculo", quando: "2026-05-08T08:02", origem: "Compra 1047", origemSub: "NF-e 8810/1 · Metais Sul", prod: "INS-014", local: "deposito", qOrig: "5.000 un", qEst: 5000, mesmaUn: true, gerado: "Ana (compras)", situacao: "aberta",
      nota: { xProd: "ILHOS METALICO N12 C/1000", cProd: "IM-12", cEAN: "7890000044120", uCom: "UN", qCom: 5000, uTrib: "UN", qTrib: 5000, vProd: 600 },
      proposto: null, sugestoes: ["INS-014"],
      tl: [["2026-05-08T08:02", "Nota importada; ninguém ligou o item", "Sistema"]] },
    { id: "p5", aba: "pend", tipo: "ajuste", quando: "2026-05-07T16:05", origem: "Ajuste 143", origemSub: "placa riscada no corte", prod: "PROD-310", local: "matriz", qOrig: "−3,00 m²", qEst: -3, itens: [{ sku: "PROD-310", qtd: -3 }], gerado: "Bruna (depósito)", situacao: "aberta", motivo: "Placa riscada no corte da OS 2240",
      tl: [["2026-05-07T16:05", "Ajuste lançado; aguarda aprovação", "Bruna (depósito)"]] },
    { id: "p6", aba: "pend", tipo: "requisicao", quando: "2026-05-08T07:55", origem: "OS 2231", origemSub: "Fachada Padaria Sol", prod: "PROD-022", local: "matriz", destino: "producao", qOrig: "18,00 m²", qEst: 18, gerado: "Diego (PCP)", situacao: "aberta", motivo: "Separar para a impressão de amanhã",
      tl: [["2026-05-08T07:55", "Requisição de material da OS", "Diego (PCP)"]] },
    { id: "p7", aba: "pend", tipo: "quarentena", quando: "2026-05-06T11:20", origem: "Devolução 64", origemSub: "Venda 4390 · cliente devolveu", prod: "PROD-310", local: "avariados", qOrig: "1,00 m²", qEst: 1, gerado: "Larissa (balcão)", situacao: "aberta", motivo: "Placa com risco na película; cliente diz que veio assim",
      tl: [["2026-05-06T11:20", "Devolução com motivo defeito: entrou em Avariados", "Larissa (balcão)"]] },
    { id: "p8", aba: "pend", tipo: "vinculo", quando: "2026-05-02T10:00", origem: "Compra 1039", origemSub: "NF-e 5402/1 · Alfa Mídias", prod: "INS-022", local: "deposito", qOrig: "6 UN", qEst: null, gerado: "Ana (compras)", situacao: "recusada", aprovador: { nome: "Wagner", em: "2026-05-02T14:22" }, recusa: "Produto errado: a nota é tinta magenta avulsa, não o kit CMYK",
      nota: { xProd: "TINTA SOLV MAGENTA 5L", cProd: "TSM-5", cEAN: "SEM GTIN", uCom: "UN", qCom: 6, uTrib: "UN", qTrib: 6, vProd: 3240 }, proposto: "INS-022", sugestoes: ["INS-022"],
      tl: [["2026-05-02T10:00", "Propôs Tinta solvente CMYK 5L", "Ana (compras)"], ["2026-05-02T14:22", "Recusou: produto errado", "Wagner"]] },

    { id: "c1", aba: "comp", tipo: "reserva", quando: "2026-05-07T10:12", origem: "Venda 4410", origemSub: "Padaria Sol · aprovada pelo cliente", prod: "PROD-200", local: "matriz", qEst: 60, baixado: 0, gerado: "Larissa (balcão)", situacao: "active", expira: "2026-05-14", tl: [["2026-05-07T10:12", "Cliente aprovou o orçamento; material reservado", "Larissa (balcão)"]] },
    { id: "c2", aba: "comp", tipo: "reserva", quando: "2026-05-08T09:30", origem: "Venda 4415", origemSub: "Auto Center Rota", prod: "PROD-022", local: "centro", qEst: 40, baixado: 0, gerado: "Larissa (balcão)", situacao: "active", expira: "2026-05-11", tl: [["2026-05-08T09:30", "Material reservado na aprovação", "Larissa (balcão)"]] },
    { id: "c3", aba: "comp", tipo: "empenho", quando: "2026-05-05T08:10", origem: "OS 2231", origemSub: "Fachada Padaria Sol · em produção", prod: "PROD-022", local: "matriz", qEst: 120, baixado: 22, gerado: "Diego (PCP)", situacao: "active", tl: [["2026-05-05T08:10", "OS liberada; 120 m² empenhados", "Diego (PCP)"], ["2026-05-07T14:00", "Apontamento baixou 22 m²", "Marcos (impressão)"]] },
    { id: "c4", aba: "comp", tipo: "empenho", quando: "2026-05-07T13:00", origem: "OS 2240", origemSub: "Totem em ACM · aguardando corte", prod: "PROD-310", local: "matriz", qEst: 12, baixado: 0, gerado: "Diego (PCP)", situacao: "active", tl: [["2026-05-07T13:00", "OS liberada; 12 m² empenhados", "Diego (PCP)"]] },
    { id: "c5", aba: "comp", tipo: "cliente", quando: "2026-05-06T16:20", origem: "OS 2244", origemSub: "Lona trazida pelo cliente", prod: "PROD-200", local: "matriz", qEst: 15, baixado: 0, gerado: "Diego (PCP)", situacao: "active", doCliente: true, tl: [["2026-05-06T16:20", "Material do cliente recebido; preso à OS 2244", "Diego (PCP)"]] },
    { id: "c6", aba: "comp", tipo: "reserva", quando: "2026-04-28T10:00", origem: "Venda 4398", origemSub: "Gráfica Ponto · orçamento não fechou", prod: "PROD-310", local: "deposito", qEst: 24, baixado: 0, gerado: "Larissa (balcão)", situacao: "expired", expira: "2026-05-05", fim: "2026-05-05T00:00", tl: [["2026-04-28T10:00", "Material reservado", "Larissa (balcão)"], ["2026-05-05T00:00", "Reserva expirou e voltou ao livre", "Sistema"]] },

    { id: "m1", aba: "mov", tipo: "entrada", quando: "2026-05-04T10:15", solicitado: "2026-05-04T10:12", origem: "Compra 1038", origemSub: "NF-e 5490/1 · Alfa Mídias", prod: "PROD-200", local: "matriz", qOrig: "1 RL", fatorTxt: "1 RL = 160 m²", qEst: 160, custoUn: 7.5, gerado: "Ana (compras)", situacao: "lancado", obs: "Entrada direta: item ligado e fator já aprovado para este fornecedor." },
    { id: "m2", aba: "mov", tipo: "saida", quando: "2026-05-07T17:10", origem: "Venda 4402", origemSub: "Gráfica Ponto · finalizada", prod: "PROD-022", local: "centro", qOrig: "6,00 m²", qEst: -6, custoUn: 5.8, gerado: "Larissa (balcão)", situacao: "lancado" },
    { id: "m3", aba: "mov", tipo: "apontamento", quando: "2026-05-05T15:30", origem: "OS 2228", origemSub: "Banner 3,00 × 6,00 m · Venda 4396", prod: "PROD-200", local: "matriz", qOrig: "18,00 m²", qEst: -18, custoUn: 7.5, gerado: "Marcos (impressão)", situacao: "lancado", obs: "Matéria-prima retirada do estoque no apontamento do item." },
    { id: "m4", aba: "mov", tipo: "devcompra", quando: "2026-05-03T16:40", solicitado: "2026-05-03T09:00", origem: "Devolução de compra 21", origemSub: "motivo: garantia · Tintas Norte", prod: "INS-022", local: "deposito", qOrig: "1 un", qEst: -1, gerado: "Bruna (depósito)", aprovador: { nome: "Wagner", em: "2026-05-03T16:35" }, situacao: "lancado", obs: "Garantia: só movimento de estoque; a conta a pagar não muda." },
  ];
  // Transferências do shell que já nascem pendentes (US-ESTOQUE-001) entram como pendência.
  D.TRANSF.filter((t) => t.status === "pending").forEach((t) => linhas.push(linhaDeTransf(t)));
  // Ajustes e transferências já concluídos do shell aparecem como movimento, com quem aprovou.
  D.AJUSTES.forEach((a) => linhas.push(movDeAjuste(a)));
  D.TRANSF.filter((t) => D.STATUS_TRF[t.status].move).forEach((t) => linhas.push(movDeTransf(t)));
  return { linhas, delta: { "PROD-310": { avariados: 1 } }, seq: 1 };
}

// ══════════ pontes com o shell ══════════
function linhaDeAjuste(novo, quem, id) {
  const itens = novo.itens.map((i) => ({ sku: i.sku, qtd: -Math.abs(i.qtd), lote: i.lote || "" }));
  const p = E().acharProd(itens[0].sku);
  return { id, aba: "pend", tipo: "ajuste", quando: AGORA, origem: "Ajuste (" + E().TIPOS[novo.tipo].toLowerCase() + ")", origemSub: novo.motivo || "ajuste manual", prod: itens[0].sku, local: novo.local,
    qOrig: sinal(itens[0].qtd, p.un), qEst: itens[0].qtd, itens, gerado: quem, situacao: "aberta", motivo: novo.motivo || "—",
    shell: { kind: "ajuste", novo }, tl: [[AGORA, "Lançado; aguarda aprovação", quem]] };
}
function linhaDeContagem(c, quem, id) {
  const D = E();
  const itens = D.divergencias(c).map((i) => ({ sku: i.sku, qtd: i.contado - i.sistema, lote: i.lote || "", contado: i.contado, sistema: i.sistema }));
  const p = D.acharProd(itens[0].sku);
  return { id, aba: "pend", tipo: "contagem", quando: AGORA, origem: "Contagem " + c.id, origemSub: "fechada na aba Contagem", prod: itens[0].sku, local: c.local,
    qOrig: itens.length + (itens.length === 1 ? " divergência" : " divergências"), qEst: itens[0].qtd, itens, gerado: quem, situacao: "aberta", motivo: "Diferença da " + c.id,
    shell: { kind: "contagem", id: c.id }, tl: [[c.data + "T08:00", "Contagem aberta", c.por], [AGORA, "Contagem fechada com " + itens.length + " divergência(s)", quem]] };
}
function linhaDeTransf(t) {
  const p = E().acharProd(t.itens[0].sku);
  return { id: "pt-" + t.id, aba: "pend", tipo: "transferencia", quando: t.data + "T09:00", origem: t.id, origemSub: nomeLocal(t.de) + " → " + nomeLocal(t.para), prod: t.itens[0].sku, local: t.de, destino: t.para,
    qOrig: qtd(t.itens[0].qtd, p.un), qEst: t.itens[0].qtd, itens: t.itens.map((i) => ({ ...i })), gerado: t.por, situacao: "aberta", motivo: t.obs || "—",
    shell: { kind: "trf", id: t.id }, tl: [[t.data + "T09:00", "Transferência pedida", t.por]] };
}
function movDeAjuste(a) {
  const p = E().acharProd(a.itens[0].sku);
  return { id: "m-" + a.id, aba: "mov", tipo: "ajuste", quando: a.data + "T18:00", solicitado: a.data + "T09:00", origem: a.id, origemSub: a.motivo, prod: a.itens[0].sku, local: a.local,
    qOrig: sinal(-a.itens[0].qtd, p.un), qEst: -a.itens[0].qtd, itens: a.itens.map((i) => ({ ...i, qtd: -i.qtd })), custoUn: p.custo, gerado: a.por, aprovador: { nome: "Wagner", em: a.data + "T18:00" }, situacao: "lancado" };
}
function movDeTransf(t) {
  const p = E().acharProd(t.itens[0].sku);
  return { id: "m-" + t.id, aba: "mov", tipo: "transferencia", quando: t.data + "T17:00", solicitado: t.data + "T09:00", origem: t.id, origemSub: t.obs || nomeLocal(t.de) + " → " + nomeLocal(t.para), prod: t.itens[0].sku, local: t.de, destino: t.para,
    qOrig: qtd(t.itens[0].qtd, p.un), qEst: t.itens[0].qtd, itens: t.itens.map((i) => ({ ...i })), gerado: t.por, aprovador: { nome: "Wagner", em: t.data + "T16:58" }, situacao: "lancado" };
}

// ══════════ contas do saldo ══════════
const saldoDe = (st, sku, local) => { const p = E().acharProd(sku); const base = LOC_EXTRA[local] ? 0 : E().saldo(p, local); return base + (((st.delta[sku] || {})[local]) || 0); };
function numeros(st, sku) {
  const D = E();
  const locs = [...Object.keys(D.LOCAIS), ...Object.keys(LOC_EXTRA)];
  const porLocal = locs.map((k) => [k, saldoDe(st, sku, k)]).filter(([, v]) => Math.abs(v) > 1e-9);
  const saldoTot = porLocal.reduce((s, [, v]) => s + v, 0);
  const quarentena = saldoDe(st, sku, "avariados");
  const ativos = st.linhas.filter((l) => l.aba === "comp" && l.prod === sku && l.situacao === "active");
  const reservado = ativos.filter((l) => l.tipo === "reserva").reduce((a, l) => a + l.qEst - l.baixado, 0);
  const empenhado = ativos.filter((l) => l.tipo === "empenho").reduce((a, l) => a + l.qEst - l.baixado, 0);
  const doCliente = ativos.filter((l) => l.doCliente).reduce((a, l) => a + l.qEst, 0);
  const aEntrar = st.linhas.filter((l) => PENDENTE(l) && l.prod === sku && (l.tipo === "conversao" || l.tipo === "inicial" || (l.tipo === "vinculo" && l.mesmaUn))).reduce((a, l) => a + (l.qEst || 0), 0);
  const aSair = st.linhas.filter((l) => PENDENTE(l) && l.prod === sku && (l.tipo === "ajuste" || l.tipo === "contagem") && l.qEst < 0).reduce((a, l) => a - l.qEst, 0);
  const livre = Math.max(0, saldoTot - quarentena - reservado - empenhado);
  return { porLocal, saldoTot, quarentena, reservado, empenhado, doCliente, aEntrar, aSair, livre };
}
const mexe = (delta, sku, local, d) => {
  const x = { ...delta, [sku]: { ...(delta[sku] || {}) } };
  x[sku][local] = Math.round((((x[sku][local]) || 0) + d) * 1000) / 1000;
  return x;
};

function podeAprovar(l, linhas, aprova) {
  if (!aprova) return "Exige a permissão de aprovar movimentação.";
  if (!PENDENTE(l)) return "Já decidida.";
  if (l.tipo === "vinculo" && !l.proposto) return "Escolha o produto antes de aprovar.";
  if (l.tipo === "conversao" && !l.fator) return "Informe o fator antes de aprovar.";
  if (l.depende) { const d = linhas.find((x) => x.id === l.depende); if (d && d.situacao !== "aprovada") return "Aprove o vínculo do item antes da conversão."; }
  return null;
}

// Aplica as aprovações e devolve o novo estado + os efeitos que o shell precisa espelhar.
function aplicar(st, ids, quem, aprova) {
  let delta = st.delta; const novas = []; const efeitos = []; const msgs = []; let feitas = 0, puladas = 0;
  const atual = st.linhas.slice();
  ids.forEach((id) => {
    const i = atual.findIndex((x) => x.id === id); if (i < 0) return;
    const l = atual[i];
    if (podeAprovar(l, atual, aprova)) { puladas++; return; }
    const em = AGORA;
    let mov = null;
    const p = prodDe(l);
    if (l.tipo === "vinculo") {
      if (l.conv) msgs.push("Vínculo gravado para o fornecedor. O item segue na conversão.");
      else if (l.mesmaUn) { delta = mexe(delta, l.proposto, l.local, l.qEst); mov = { tipo: "entrada", prod: l.proposto, qOrig: l.qOrig, qEst: l.qEst, custoUn: l.nota.vProd / l.qEst, obs: "Entrou com a data e o custo da nota. As próximas notas deste fornecedor ligam sozinhas." }; }
    } else if (l.tipo === "conversao") {
      const q = l.qtdOrig * l.fator;
      delta = mexe(delta, l.prod, l.local, q);
      mov = { tipo: "entrada", qOrig: l.qOrig, fatorTxt: "1 " + l.unOrig + " = " + nf(l.fator, l.fator % 1 ? 2 : 0) + " " + p.un, qEst: q, custoUn: l.custoTotal / q, obs: "Fator gravado para o fornecedor; as próximas notas convertem sozinhas." };
    } else if (l.tipo === "ajuste" || l.tipo === "contagem" || l.tipo === "inicial") {
      (l.itens || [{ sku: l.prod, qtd: l.qEst }]).forEach((it) => { delta = mexe(delta, it.sku, l.local, it.qtd); });
      mov = { tipo: l.tipo === "inicial" ? "inicial" : "ajuste", qOrig: l.qOrig, qEst: l.qEst, itens: l.itens, custoUn: p.custo };
    } else if (l.tipo === "transferencia" || l.tipo === "requisicao") {
      (l.itens || [{ sku: l.prod, qtd: l.qEst }]).forEach((it) => { delta = mexe(mexe(delta, it.sku, l.local, -it.qtd), it.sku, l.destino, it.qtd); });
      mov = { tipo: "transferencia", qOrig: l.qOrig, qEst: l.qEst, itens: l.itens, obs: l.tipo === "requisicao" ? "Material separado e entregue à produção; o apontamento baixa do local Produção." : null };
    } else if (l.tipo === "quarentena") {
      const dest = l.destinoQ || "liberar";
      delta = mexe(delta, l.prod, "avariados", -l.qEst);
      if (dest === "liberar") delta = mexe(delta, l.prod, "matriz", l.qEst);
      mov = { tipo: dest === "liberar" ? "transferencia" : "saida", qOrig: l.qOrig, qEst: dest === "liberar" ? l.qEst : -l.qEst, obs: dest === "liberar" ? "Liberada de Avariados para o livre." : dest === "garantia" ? "Enviada ao fornecedor em garantia; volta trocada." : "Descartada com motivo." };
    }
    atual[i] = { ...l, situacao: "aprovada", aprovador: { nome: quem, em }, tl: (l.tl || []).concat([[em, "Aprovou", quem]]) };
    if (mov) novas.push({ id: "mv-" + id + "-" + st.seq, aba: "mov", quando: em, solicitado: l.quando, origem: l.origem, origemSub: l.origemSub, prod: l.prod, local: l.tipo === "quarentena" ? "avariados" : l.local, destino: l.tipo === "quarentena" ? (l.destinoQ || "liberar") === "liberar" ? "matriz" : undefined : l.destino, gerado: l.gerado, aprovador: { nome: quem, em }, situacao: "lancado", ...mov });
    if (l.shell) efeitos.push(l.shell);
    feitas++;
  });
  const partes = [];
  if (feitas) partes.push(feitas === 1 ? "1 pendência aprovada" : feitas + " pendências aprovadas");
  if (novas.length) partes.push(novas.length === 1 ? "1 movimento lançado no saldo" : novas.length + " movimentos lançados no saldo");
  if (puladas) partes.push(puladas + " ficaram: falta escolher produto, informar fator ou aprovar o vínculo antes");
  return { st: { ...st, linhas: atual.concat(novas), delta, seq: st.seq + 1 }, efeitos, msg: (partes.join(" · ") || "Nada aprovado") + (msgs.length ? ". " + msgs[0] : ".") };
}

// ══════════ peças visuais ══════════
// StatusBadge do DS pede kind + value; estes valores não estão no mapa do domínio "documento",
// então o tom vai por `tone` com `label` — o uso que o .d.ts prevê para status que o mapa não conhece.
const Tipo = ({ t }) => { const { StatusBadge } = DS(); const x = TIPOS[t] || [t, "info"]; return StatusBadge ? <StatusBadge kind="documento" value={t} label={x[0]} tone={x[1]} /> : <span>{x[0]}</span>; };
const Sit = ({ s }) => { const { StatusBadge } = DS(); const x = SIT[s] || [s, "neutral"]; return StatusBadge ? <StatusBadge kind="documento" value={s} label={x[0]} tone={x[1]} /> : <span>{x[0]}</span>; };

function FaixaProduto({ st, sku, limpar }) {
  const { Button, KpiCard } = DS();
  const p = E().acharProd(sku);
  const n = numeros(st, sku);
  const tot = Math.max(n.saldoTot, 0.0001);
  const pc = (v) => Math.max(0, Math.min(100, (v / tot) * 100)) + "%";
  const cartoes = [
    ["Saldo", n.saldoTot, "default"], ["Reservado", n.reservado, "info"], ["Empenhado", n.empenhado, "info"],
    n.quarentena > 0 ? ["Avariados", n.quarentena, "danger"] : null, ["Livre (pode vender)", n.livre, "success"],
    ["A entrar", n.aEntrar, "default"], n.aSair > 0 ? ["A sair", -n.aSair, "warning"] : null, n.doCliente > 0 ? ["Do cliente", n.doCliente, "default"] : null,
  ].filter(Boolean);
  return (
    <div className="estm-faixa" aria-label={"Números de " + p.nome}>
      <div className="estm-faixa-t">
        <div><b>{p.nome}</b><small>{p.sku} · {n.porLocal.map(([k, v]) => nomeLocal(k) + " " + qtd(v, p.un)).join(" · ") || "sem saldo em nenhum local"}</small></div>
        {Button && <Button variant="ghost" size="sm" onClick={limpar}>Limpar filtro</Button>}
      </div>
      {/* KpiCard do DS (leitura). A barra abaixo continua feita à mão: o DS não tem barra de várias partes. */}
      {KpiCard && <div className="estm-nums">
        {cartoes.map((c) => (
          <KpiCard key={c[0]} label={c[0]} tone={c[2]}
            value={c[0] === "A entrar" ? (c[1] ? "+" + qtd(c[1], p.un) : "—") : c[1] < 0 ? "−" + qtd(-c[1], p.un) : qtd(c[1], p.un)} />))}
      </div>}
      <div className="estm-barra" role="img" aria-label={"Livre " + qtd(n.livre, p.un) + " de " + qtd(n.saldoTot, p.un)}>
        <span className="res" style={{ width: pc(n.reservado) }} /><span className="emp" style={{ width: pc(n.empenhado) }} />
        <span className="neg" style={{ width: pc(n.quarentena) }} /><span className="pos" style={{ width: pc(n.livre) }} />
      </div>
      <p className="estm-dica">As três visões abaixo mostram só este produto. Abra um empenho ou uma reserva antiga para ver de que venda ou OS se trata e liberar, se for o caso.</p>
    </div>
  );
}

function BarraLote({ sel, linhas, aprova, onAprovar, onLimpar }) {
  const { BulkBar, Alert } = DS();
  const ok = sel.filter((l) => !podeAprovar(l, linhas, aprova));
  const efeitos = {};
  ok.forEach((l) => {
    const p = prodDe(l); if (!p) return;
    if (l.tipo === "transferencia" || l.tipo === "requisicao") { efeitos[p.nome + " (" + localTxt(l) + ")"] = ["move", l.qEst, p.un]; return; }
    let d = 0;
    if (l.tipo === "conversao") d = l.qtdOrig * l.fator;
    else if (["ajuste", "contagem", "inicial"].includes(l.tipo) || (l.tipo === "vinculo" && l.mesmaUn)) d = (l.itens ? l.itens.filter((i) => i.sku === l.prod).reduce((s, i) => s + i.qtd, 0) : l.qEst) || 0;
    if (d) efeitos[p.nome] = ["saldo", ((efeitos[p.nome] && efeitos[p.nome][1]) || 0) + d, p.un];
  });
  const lista = Object.entries(efeitos);
  const faltam = sel.length - ok.length;
  // BulkBar do DS (contagem + ações) preso no rodapé da tela, como no protótipo do [L]. O resumo do
  // efeito no saldo vai num Alert do DS logo acima — o BulkBar não tem lugar para ele, e mostrar o
  // antes de aprovar é a regra de estoque. Fixo, não sticky: o .mp-body não rola, e o sticky
  // deixava a barra abaixo da área visível (medido: topo em 1.301 px numa janela de 900 px).
  const titulo = lista.length ? "Ao aprovar, o saldo muda assim" : "Só grava vínculo ou decisão, sem mexer no saldo";
  return (
    <div className="estm-lote" role="region" aria-label="Aprovação em lote">
      {Alert && <div className="estm-lote-fundo"><Alert tone={faltam > 0 || !aprova ? "warning" : "info"} title={titulo}>
        {lista.length > 0 && <ul className="estm-lote-ef">{lista.map(([k, v]) => <li key={k}>{k}: <b className={"mono " + (v[0] === "move" ? "" : v[1] >= 0 ? "estm-pos" : "estm-neg")}>{v[0] === "move" ? "move " + qtd(v[1], v[2]) : sinal(v[1], v[2])}</b></li>)}</ul>}
        {(faltam > 0 || !aprova) && <span>{!aprova ? "Exige a permissão de aprovar movimentação." : faltam + (faltam === 1 ? " ainda não pode ser aprovada" : " ainda não podem ser aprovadas") + ": falta produto, fator ou o vínculo anterior."}</span>}
      </Alert></div>}
      {BulkBar && <BulkBar count={sel.length} label={sel.length === 1 ? "selecionada" : "selecionadas"} onClose={onLimpar}
        actions={aprova && ok.length ? [{ label: "Aprovar " + ok.length + (ok.length < sel.length ? " de " + sel.length : ""), onClick: () => onAprovar(ok.map((l) => l.id)) }] : []} />}
    </div>
  );
}

function Gaveta({ l, st, aprova, editar, onAprovar, onRecusar, onLiberar, onFechar, verProduto, aviso }) {
  const { Drawer, DrawerSection, Button, Alert, Textarea, Input, RadioGroup, DataGrid, Timeline } = DS();
  const [modo, setModo] = useState(null);
  const [motivo, setMotivo] = useState("");
  useEffect(() => { setModo(null); setMotivo(""); }, [l.id]);
  if (!Drawer) return null;
  const D = E();
  const p = prodDe(l);
  const un = unDe(l);
  const bloqueio = PENDENTE(l) ? podeAprovar(l, st.linhas, aprova) : null;
  const t = TIPOS[l.tipo] || [l.tipo];
  let corpo = null;

  if (l.tipo === "vinculo") {
    corpo = <>
      <DrawerSection title="Na nota">
        <dl className="estm-kv"><dt>Descrição (xProd)</dt><dd>{l.nota.xProd}</dd><dt>Código (cProd)</dt><dd className="mono">{l.nota.cProd}</dd><dt>EAN (cEAN)</dt><dd className="mono">{l.nota.cEAN}</dd>
          <dt>Comercial</dt><dd className="mono">{l.nota.qCom} {l.nota.uCom}</dd><dt>Tributável</dt><dd className="mono">{l.nota.qTrib} {l.nota.uTrib}</dd><dt>Valor</dt><dd className="mono">{D.fmt(l.nota.vProd)}</dd></dl>
      </DrawerSection>
      <DrawerSection title="No estoque">
        {RadioGroup && <RadioGroup name={"vinc-" + l.id} value={l.proposto || ""} disabled={!PENDENTE(l)}
          onChange={(v) => editar(l.id, { proposto: v, situacao: "proposta" })}
          options={(l.sugestoes || []).map((s) => { const q = D.acharProd(s); return { value: s, label: q.nome + " · " + q.sku + " · unidade " + q.un + " · saldo " + qtd(numeros(st, s).saldoTot, q.un) }; })} />}
        {Button && <Button variant="ghost" size="sm" disabled={!PENDENTE(l)} onClick={() => aviso("Criar produto pela nota pede a permissão própria e abre o cadastro com os dados do item.")}>Criar produto pela nota</Button>}
      </DrawerSection>
      {Alert && <Alert tone="info" title="Ligação nunca é automática pela descrição">Só pelo vínculo do fornecedor ou por EAN único. {l.conv ? "A unidade da nota (" + l.nota.uCom + ") é diferente da do produto: aprovado o vínculo, o item segue para a pendência de conversão." : l.mesmaUn ? "A unidade é a mesma: aprovado, o item entra no saldo com a data e o custo da nota." : ""} As próximas notas deste fornecedor ligam sozinhas.</Alert>}
    </>;
  } else if (l.tipo === "conversao") {
    const f = l.fator; const q = f ? l.qtdOrig * f : null; const cu = q ? l.custoTotal / q : null; const dif = cu ? (cu / p.custo - 1) * 100 : 0;
    const vinc = l.depende ? st.linhas.find((x) => x.id === l.depende) : null;
    corpo = <>
      <DrawerSection title="Conta da conversão">
        <div className="estm-dupla">
          {Input && <Input label={"1 " + l.unOrig + " da nota = (" + p.un + ")"} value={f == null ? "" : String(f).replace(".", ",")} placeholder={l.sugerido ? String(l.sugerido).replace(".", ",") : ""} disabled={!PENDENTE(l)}
            help={"Quantos " + p.un + " cabem em 1 " + l.unOrig + "."}
            onChange={(e) => { const v = Number(e.target.value.replace(",", ".")); editar(l.id, { fator: v > 0 ? v : null, qEst: v > 0 ? l.qtdOrig * v : null, situacao: v > 0 ? "proposta" : "aberta" }); }} />}
          <div><p className="estm-dica">Sugerido por {l.fonte}.</p>
            {l.sugerido && !f && PENDENTE(l) && Button && <Button variant="ghost" size="sm" onClick={() => editar(l.id, { fator: l.sugerido, qEst: l.qtdOrig * l.sugerido, situacao: "proposta" })}>Usar {nf(l.sugerido, 2)}</Button>}</div>
        </div>
        <div className="estm-conta">{f ? <><div>{nf(l.qtdOrig, 0)} {l.unOrig} × {nf(f, f % 1 ? 2 : 0)} = <b>{qtd(q, p.un)}</b></div><div>custo {D.fmt(l.custoTotal)} ÷ {nf(q, 2)} = <b>{D.fmt(cu)} / {p.un}</b></div></> : <div className="dim">Informe o fator para ver a conta.</div>}</div>
        {f && Math.abs(dif) > 20 && Alert && <Alert tone="warning" title="Confira o fator">O custo convertido ficou {nf(Math.abs(dif), 0)}% {dif > 0 ? "acima" : "abaixo"} do último custo ({D.fmt(p.custo)}). Um erro aqui erra saldo e custo na mesma proporção.</Alert>}
        {f && Math.abs(dif) <= 20 && <p className="estm-dica">Último custo {D.fmt(p.custo)} / {p.un}: diferença de {nf(dif, 1)}%.</p>}
        {l.base && <p className="estm-dica">Conversão entre naturezas diferentes ({l.base}). A base fica gravada com o fator.</p>}
      </DrawerSection>
      {vinc && Alert && <Alert tone={vinc.situacao === "aprovada" ? "success" : "warning"} title="Vínculo do item">{vinc.situacao === "aprovada" ? "Aprovado." : "Ainda pendente. Aprove o vínculo primeiro."}</Alert>}
    </>;
  } else if (l.aba === "pend" && (MANUAIS.includes(l.tipo) || l.tipo === "requisicao")) {
    const itens = l.itens || [{ sku: l.prod, qtd: l.qEst }];
    const move = l.tipo === "transferencia" || l.tipo === "requisicao";
    corpo = <>
      <DrawerSection title={l.tipo === "requisicao" ? "Material para a OS" : "Lançamento"}>
        <dl className="estm-kv"><dt>Local</dt><dd>{localTxt(l)}</dd><dt>Motivo</dt><dd>{l.motivo}</dd></dl>
        {DataGrid && <DataGrid caption={"Itens de " + l.origem} pagination={false} density="compact"
          columns={[
            { key: "prod", label: "Produto" },
            ...(l.tipo === "contagem" ? [{ key: "sis", label: "Sistema", align: "right", mono: true }, { key: "cont", label: "Contado", align: "right", mono: true }] : []),
            { key: "q", label: move ? "Move" : "Diferença", align: "right", mono: true },
            { key: "orig", label: nomeLocal(l.local) + ": antes → depois", align: "right", mono: true },
            ...(move ? [{ key: "dest", label: nomeLocal(l.destino) + ": antes → depois", align: "right", mono: true }] : []),
          ]}
          rows={itens.map((it) => { const q = D.acharProd(it.sku); const a = saldoDe(st, it.sku, l.local); const dep = move ? a - it.qtd : a + it.qtd; const b = move ? saldoDe(st, it.sku, l.destino) : 0; return {
            id: it.sku + (it.lote || ""), state: dep < 0 ? "urgent" : undefined,
            cells: {
              prod: { primary: q.nome, sub: q.sku + (it.lote ? " · lote " + it.lote : "") },
              sis: qtd(it.sistema, q.un), cont: qtd(it.contado, q.un),
              q: move ? qtd(it.qtd, q.un) : sinal(it.qtd, q.un),
              orig: qtd(a, q.un) + " → " + qtd(dep, q.un),
              dest: qtd(b, q.un) + " → " + qtd(b + it.qtd, q.un),
            } }; })} />}
      </DrawerSection>
      {Alert && <Alert tone="info" title={PENDENTE(l) ? "Nada disso mexe no saldo até a aprovação" : "Aplicado na aprovação"}>Toda movimentação manual passa por aqui. A aprovação aplica com a data do lançamento.{l.shell ? " Aprovada, aparece também na aba " + (l.shell.kind === "trf" ? "Transferências." : "Ajustes.") : ""}</Alert>}
    </>;
  } else if (l.tipo === "quarentena") {
    const dest = l.destinoQ || "liberar";
    corpo = <DrawerSection title="O que fazer com a peça">
      <dl className="estm-kv"><dt>Produto</dt><dd>{p.nome}</dd><dt>Quantidade</dt><dd className="mono">{qtd(l.qEst, un)}</dd><dt>Motivo da devolução</dt><dd>{l.motivo}</dd></dl>
      {RadioGroup && <RadioGroup name={"dest-" + l.id} value={dest} disabled={!PENDENTE(l)} onChange={(v) => editar(l.id, { destinoQ: v })}
        options={DESTINOS_Q.map((o) => ({ value: o[0], label: o[1] }))} />}
      <p className="estm-dica">{(DESTINOS_Q.find((o) => o[0] === dest) || DESTINOS_Q[0])[2]}</p>
    </DrawerSection>;
  } else if (l.aba === "comp") {
    corpo = <>
      <DrawerSection title={l.tipo === "empenho" ? "Empenho da OS" : l.tipo === "cliente" ? "Material do cliente" : "Reserva"}>
        <dl className="estm-kv"><dt>Documento</dt><dd>{l.origem}</dd><dt>Produto</dt><dd>{p.nome}</dd><dt>Quantidade</dt><dd className="mono">{qtd(l.qEst, un)}</dd><dt>Já baixado</dt><dd className="mono">{qtd(l.baixado, un)}</dd>
          <dt>Ainda segura</dt><dd className="mono"><b>{l.situacao === "active" ? qtd(l.qEst - l.baixado, un) : "—"}</b></dd>
          <dt>Prazo</dt><dd>{l.expira ? D.fmtData(l.expira) : l.doCliente ? "enquanto a OS existir" : "até a OS terminar"}</dd></dl>
      </DrawerSection>
      {Alert && <Alert tone="info" title="Não mexe no saldo">{l.doCliente ? "Material do cliente não entra no livre nem no custo: fica preso a esta OS." : "Reserva e empenho só tiram do livre. Quem baixa é a venda final, o apontamento ou a conclusão da OS."}</Alert>}
    </>;
  } else {
    corpo = <DrawerSection title="Movimento">
      <dl className="estm-kv"><dt>Documento</dt><dd>{l.origem}</dd><dt>Material</dt><dd>{nomeMat(l)}</dd><dt>Local</dt><dd>{localTxt(l)}</dd><dt>Na origem</dt><dd className="mono">{l.qOrig || "—"}</dd>
        {l.fatorTxt && <><dt>Fator</dt><dd className="mono">{l.fatorTxt}</dd></>}
        <dt>No estoque</dt><dd className="mono"><b>{l.tipo === "transferencia" ? "move " + qtd(l.qEst, un) : sinal(l.qEst, un)}</b></dd>
        {l.custoUn && <><dt>Custo</dt><dd className="mono">{D.fmt(l.custoUn)} / {un}</dd></>}</dl>
      {l.obs && <p className="estm-dica">{l.obs}</p>}
    </DrawerSection>;
  }

  const rodape = PENDENTE(l) ? <>
      {Button && <Button variant="ghost" disabled={!aprova} onClick={() => setModo("recusar")}>Recusar</Button>}
      <span className="estm-aviso">{bloqueio || "Aplica com a data e o custo do documento de origem."}</span>
      {Button && <Button variant="primary" disabled={!!bloqueio} onClick={() => onAprovar([l.id])}>{l.tipo === "quarentena" ? "Aprovar destino" : l.tipo === "requisicao" ? "Aprovar e entregar" : "Aprovar"}</Button>}
    </> : l.aba === "comp" && l.situacao === "active" && !l.doCliente ? <>
      {Button && <Button variant="ghost" onClick={() => aviso("Abre " + l.origem + ".")}>Abrir {l.origem}</Button>}
      <span className="estm-aviso">{aprova ? "Exige motivo." : "Exige a permissão de liberar reserva."}</span>
      {Button && <Button variant="danger" disabled={!aprova} onClick={() => setModo("liberar")}>Liberar antes da hora</Button>}
    </> : <>
      {Button && <Button variant="ghost" onClick={() => aviso("Abre " + l.origem + ". Estorno e correção são feitos lá.")}>Abrir {l.origem}</Button>}
      <span className="estm-aviso">Sem ação aqui: estorno é no documento de origem.</span>
    </>;

  return (
    <Drawer open onClose={onFechar} width={620} title={l.origem} subtitle={t[0] + " · " + l.origemSub + " · gerado por " + l.gerado + " " + idade(l.quando)} badge={<Sit s={l.situacao} />}
      footer={<div className="estm estm-rod">{rodape}</div>}>
      <div className="estm estm-gaveta">
        {l.situacao === "recusada" && Alert && <Alert tone="danger" title={"Recusada por " + l.aprovador.nome}>{l.recusa}. Voltou para {l.gerado}.</Alert>}
        {l.situacao === "aprovada" && Alert && <Alert tone="success" title={"Aprovada por " + l.aprovador.nome}>Em {dataHora(l.aprovador.em)}.</Alert>}
        {corpo}
        {modo &&
          <DrawerSection title={modo === "recusar" ? "Motivo da recusa" : "Motivo da liberação"}>
            {Textarea ? <Textarea rows={3} value={motivo} onChange={(e) => setMotivo(e.target.value)} placeholder={modo === "recusar" ? "Ex.: produto errado, fator não confere" : "Ex.: cliente desistiu da venda"} />
              : <textarea value={motivo} onChange={(e) => setMotivo(e.target.value)} />}
            <div className="estm-acoes">
              {Button && <Button variant="ghost" size="sm" onClick={() => { setModo(null); setMotivo(""); }}>Voltar</Button>}
              {Button && <Button variant="danger" size="sm" disabled={motivo.trim().length < 3} onClick={() => (modo === "recusar" ? onRecusar(l.id, motivo.trim()) : onLiberar(l.id, motivo.trim()))}>{modo === "recusar" ? "Recusar" : "Liberar"}</Button>}
            </div>
          </DrawerSection>}
        <DrawerSection title="Linha do tempo">
          {Timeline && <Timeline dense entries={(l.tl || [[l.quando, "Lançado", l.gerado]]).concat(l.aba === "mov" && l.aprovador && !(l.tl || []).length ? [[l.aprovador.em, "Aprovou", l.aprovador.nome]] : [])
            .map((e, i) => ({ id: i, time: dataHora(e[0]), actor: e[2], action: e[1], tone: /^Recusou/.test(e[1]) ? "danger" : /^Aprovou/.test(e[1]) ? "success" : "default" }))} />}
        </DrawerSection>
        {p && Button && <div><Button variant="ghost" size="sm" onClick={() => verProduto(l.prod)}>Filtrar a lista por {p.nome}</Button></div>}
      </div>
    </Drawer>
  );
}

// ══════════ a aba ══════════
const COLS = {
  pend: ["sol", "mov", "tipo", "origem", "mat", "local", "orig", "fator", "est", "por", "aprov", "sit"],
  comp: ["sol", "mov", "tipo", "origem", "mat", "local", "q", "baixado", "segura", "prazo", "por", "sit"],
  mov: ["sol", "mov", "tipo", "origem", "mat", "local", "orig", "fator", "est", "custo", "por", "aprov", "sit"],
};
const COLDEF = {
  sol: { label: "Solicitado em", mono: true, width: 120, sortable: true, sortValue: (r) => dSol(r.raw) },
  mov: { label: "Movimentado em", mono: true, width: 130, sortable: true, sortValue: (r) => dMov(r.raw) || "" },
  tipo: { label: "Tipo", width: 130, sortable: true, sortValue: (r) => r.raw.tipo },
  origem: { label: "Origem", width: 190, resizable: true },
  mat: { label: "Material", width: 220, resizable: true },
  local: { label: "Local", width: 160 },
  orig: { label: "Na origem", align: "right", mono: true, width: 110 },
  fator: { label: "Fator", mono: true, width: 130 },
  est: { label: "No estoque", align: "right", mono: true, width: 130 },
  custo: { label: "Custo", align: "right", mono: true, width: 110, preco: true },
  q: { label: "Quantidade", align: "right", mono: true, width: 110 },
  baixado: { label: "Baixado", align: "right", mono: true, width: 100 },
  segura: { label: "Ainda segura", align: "right", mono: true, width: 120 },
  prazo: { label: "Prazo", width: 130 },
  por: { label: "Gerado por", width: 140 },
  aprov: { label: "Aprovador", width: 140 },
  sit: { label: "Situação", width: 110, sortable: true, sortValue: (r) => r.raw.situacao },
};
const TIPOS_DA_ABA = {
  pend: [["", "Todos os tipos"], ["vinculo", "Vínculo"], ["conversao", "Conversão"], ["manual", "Movimentação manual"], ["outros", "Requisição e avariados"]],
  comp: [["", "Todos os tipos"], ["reserva", "Reserva da venda"], ["empenho", "Empenho da OS"], ["cliente", "Material do cliente"]],
  mov: [["", "Todos os tipos"], ["entrada", "Entrada"], ["saida", "Saída"], ["apontamento", "Apontamento"], ["ajuste", "Ajuste"], ["transferencia", "Transferência"], ["outros", "Devolução de compra"]],
};
const SIT_DA_ABA = { pend: ["aberta", "proposta", "aprovada", "recusada"], comp: ["active", "consumed", "released", "expired"], mov: ["lancado"] };

function AbaMovimentacao({ papel, dense, st, setSt, onEfeitos, onPedirAjuste, onPedirTransferencia, onContar, aviso }) {
  const D = E();
  const { DataTablePro, Button, EmptyState, Alert, KpiCard, SearchInput, Select, Checkbox, DatePicker } = DS();
  const aprova = APROVA(papel);
  const quem = D.papel(papel).quem;
  const verPreco = D.can(papel, "preco");
  const [vista, setVista] = useState("pend");
  const [busca, setBusca] = useState("");
  const [fTipo, setFTipo] = useState("");
  const [fSit, setFSit] = useState("");
  const [fLocal, setFLocal] = useState("");
  const [fProd, setFProd] = useState("");
  const [fData, setFData] = useState("sol");
  const [fDe, setFDe] = useState("");
  const [fAte, setFAte] = useState("");
  const [soComigo, setSoComigo] = useState(false);
  const [sel, setSel] = useState([]);
  const [aberto, setAberto] = useState(null);
  useEffect(() => { setSel([]); }, [vista]);

  const visivel = (l) => [l.local, l.destino].filter((k) => k && D.LOCAIS[k]).some((k) => D.podeVerLocal(papel, k)) || !D.LOCAIS[l.local];
  const linhas = st.linhas.filter(visivel);
  const pendentes = linhas.filter(PENDENTE);
  const meus = (l) => l.gerado === quem || String(l.gerado).startsWith(quem + " ");
  const comigo = aprova ? pendentes : pendentes.filter(meus);
  const maisAntiga = pendentes.slice().sort((a, b) => a.quando.localeCompare(b.quando))[0];
  const conta = { pend: pendentes.length, comp: linhas.filter((l) => l.aba === "comp" && l.situacao === "active").length, mov: linhas.filter((l) => l.aba === "mov").length };
  const porTipo = (ts) => pendentes.filter((l) => ts.includes(l.tipo)).length;
  const irPend = (tipo, comigoX) => { setVista("pend"); setFTipo(tipo); setSoComigo(!!comigoX); setFSit(""); };
  const kpis = [
    { k: "comigo", ic: "clock", l: aprova ? "Para eu aprovar" : "Lançadas por mim", v: comigo.length, s: maisAntiga ? "mais antiga " + idade(maisAntiga.quando) : "nada esperando", alerta: true, go: () => irPend("", true) },
    { k: "vinculo", ic: "receipt", l: "Vínculo", v: porTipo(["vinculo"]), s: "item da nota sem produto", go: () => irPend("vinculo") },
    { k: "conversao", ic: "coins", l: "Conversão", v: porTipo(["conversao"]), s: "unidade sem fator aprovado", go: () => irPend("conversao") },
    { k: "manual", ic: "list", l: "Movimentação manual", v: porTipo(MANUAIS), s: "ajuste, transferência, contagem", go: () => irPend("manual") },
    { k: "outros", ic: "wrench", l: "Requisição e avariados", v: porTipo(["requisicao", "quarentena"]), s: "material da OS e devolução com defeito", go: () => irPend("outros") },
    { k: "comp", ic: "lock", l: "Empenhos e reservas", v: conta.comp, s: "ativos: tiram do pode vender", go: () => { setVista("comp"); setFTipo(""); setSoComigo(false); setFSit(""); } },
  ];
  const kpiAtivo = vista === "pend" ? (soComigo ? "comigo" : fTipo) : vista === "comp" ? "comp" : "";

  const lista = useMemo(() => {
    const q = semAcento(busca);
    return linhas.filter((l) => {
      if (l.aba !== vista) return false;
      if (fProd && l.prod !== fProd && !(l.itens || []).some((i) => i.sku === fProd)) return false;
      if (fDe || fAte) { const d = fData === "mov" ? dMov(l) : dSol(l); if (!d) return false; const dia = d.slice(0, 10); if (fDe && dia < fDe) return false; if (fAte && dia > fAte) return false; }
      if (fLocal && l.local !== fLocal && l.destino !== fLocal) return false;
      if (fSit && l.situacao !== fSit) return false;
      if (fTipo === "manual" && !MANUAIS.includes(l.tipo)) return false;
      if (fTipo === "outros" && vista === "pend" && !["requisicao", "quarentena"].includes(l.tipo)) return false;
      if (fTipo === "outros" && vista === "mov" && l.tipo !== "devcompra") return false;
      if (fTipo && !["manual", "outros"].includes(fTipo) && l.tipo !== fTipo) return false;
      if (soComigo && vista === "pend" && !(aprova ? PENDENTE(l) : meus(l))) return false;
      if (q) { const p = prodDe(l); if (!semAcento([l.origem, l.origemSub, p && p.nome, p && p.sku, l.nota && l.nota.cProd, l.gerado].join(" ")).includes(q)) return false; }
      return true;
    }).sort((a, b) => String((fData === "mov" || vista === "mov" ? dMov(b) : dSol(b)) || "").localeCompare(String((fData === "mov" || vista === "mov" ? dMov(a) : dSol(a)) || "")));
  }, [st, vista, busca, fTipo, fSit, fLocal, fProd, fData, fDe, fAte, soComigo, papel]);

  const editar = (id, campos) => setSt((s) => ({ ...s, linhas: s.linhas.map((l) => l.id === id ? { ...l, ...campos } : l) }));
  const aprovar = (ids) => {
    const r = aplicar(st, ids, quem, aprova);
    setSt(r.st); setSel([]); setAberto(null);
    if (r.efeitos.length) onEfeitos(r.efeitos);
    aviso(r.msg, "ok");
  };
  const recusar = (id, motivo) => {
    const l = st.linhas.find((x) => x.id === id);
    editar(id, { situacao: "recusada", recusa: motivo, aprovador: { nome: quem, em: AGORA }, tl: (l.tl || []).concat([[AGORA, "Recusou: " + motivo, quem]]) });
    setAberto(null); aviso("Recusada. Volta para " + l.gerado + " com o motivo.", "ok");
  };
  const liberar = (id, motivo) => {
    const l = st.linhas.find((x) => x.id === id);
    editar(id, { situacao: "released", fim: AGORA, tl: (l.tl || []).concat([[AGORA, "Liberou: " + motivo, quem]]) });
    setAberto(null); aviso("Liberada. O material voltou ao livre.", "ok");
  };

  const ids = COLS[vista].filter((k) => !COLDEF[k].preco || verPreco);
  const colunas = ids.map((k) => ({ key: k, ...COLDEF[k] }));
  const linhasTab = lista.map((l) => {
    const un = unDe(l); const p = prodDe(l);
    const move = l.tipo === "transferencia" || l.tipo === "requisicao";
    return {
      id: l.id, raw: l,
      state: PENDENTE(l) ? "urgent" : l.situacao === "recusada" ? "archived" : undefined,
      cells: {
        sol: { primary: dataHora(dSol(l)), sub: vista === "pend" && PENDENTE(l) ? idade(dSol(l)) : undefined },
        mov: dMov(l) ? dataHora(dMov(l)) : <span className="estm-dim">{l.situacao === "recusada" ? "não moveu" : l.aba === "comp" ? "em aberto" : "aguarda aprovação"}</span>,
        tipo: <Tipo t={l.tipo} />,
        origem: { primary: l.origem, sub: l.origemSub },
        mat: { primary: <button type="button" className="estm-link" title="Filtrar a lista por este produto" onClick={(e) => { e.stopPropagation(); setFProd(l.prod); }}>{nomeMat(l)}</button>, sub: p ? p.sku + (l.nota && l.tipo === "vinculo" ? " · na nota: " + l.nota.cProd : "") : "" },
        local: localTxt(l),
        orig: l.qOrig || "—",
        fator: l.tipo === "conversao" ? (l.fator ? "1 " + l.unOrig + " = " + nf(l.fator, l.fator % 1 ? 2 : 0) + " " + un : <span className="estm-warn">? falta</span>) : (l.fatorTxt || "—"),
        est: l.qEst == null ? "—" : <b className={move ? "" : l.qEst > 0 ? "estm-pos" : l.qEst < 0 ? "estm-neg" : ""}>{move ? "move " + qtd(l.qEst, un) : sinal(l.qEst, un)}</b>,
        custo: l.custoUn ? D.fmt(l.custoUn) : "—",
        q: qtd(l.qEst, un), baixado: qtd(l.baixado, un),
        segura: <b>{l.situacao === "active" ? qtd(l.qEst - l.baixado, un) : "—"}</b>,
        prazo: l.expira ? (l.situacao === "expired" ? "expirou " : "até ") + D.fmtData(l.expira) : l.doCliente ? "saldo separado" : "até a OS terminar",
        por: l.gerado,
        aprov: l.aprovador ? { primary: l.aprovador.nome, sub: dataHora(l.aprovador.em) } : <span className="estm-dim">{l.aba === "mov" ? "sem aprovação" : "—"}</span>,
        sit: <Sit s={l.situacao} />,
      },
    };
  });
  const selecionadas = st.linhas.filter((l) => sel.includes(l.id) && PENDENTE(l));
  const aberta = st.linhas.find((l) => l.id === aberto) || null;
  const marcavel = vista === "pend" && aprova;
  const produtos = D.PRODUTOS.filter((p) => p.enable_stock);

  return (
    <div className="estm">
      <div className="est-toolbar">
        <span className="est-tb-info">{vista === "pend" ? "A requisição: nada aqui mexe no saldo até alguém com a permissão de aprovar aprovar." : vista === "comp" ? "Reserva da venda, empenho da OS e material do cliente: tiram do pode vender, não do saldo." : "Tudo o que já mexeu no saldo. Estorno é sempre no documento de origem."}</span>
        <div className="est-sp" />
        {Button && <Button variant="ghost" size="sm" onClick={() => { onContar(); aviso("A contagem tem tela própria. Ao fechar, a diferença vira pendência aqui.", "ok"); }}>Contagem</Button>}
        {Button && D.can(papel, "criar") && <Button variant="ghost" size="sm" onClick={onPedirTransferencia}>Pedir transferência</Button>}
        {Button && D.can(papel, "criar") && <Button variant="primary" size="sm" onClick={onPedirAjuste}>Pedir ajuste</Button>}
      </div>

      {/* KpiCard variant="filter" do DS (KpiFilterCard é alias @deprecated), como Manufacturing/Produção. */}
      {KpiCard && <div className="estm-kpis" role="group" aria-label="Contadores (filtram a lista)">
        {kpis.map((k) => (
          <KpiCard key={k.k} variant="filter" label={k.l} value={k.v} sub={k.s} icon={window.JcIcon ? <window.JcIcon name={k.ic} /> : undefined}
            tone={k.alerta && k.v ? "amber" : "primary"} selected={kpiAtivo === k.k} onClick={k.go} />))}
      </div>}

      {window.CliTabs && <window.CliTabs ariaLabel="Visões da movimentação" pad={0} active={vista} onChange={(v) => { setVista(v); setFTipo(""); setFSit(""); setSoComigo(false); }}
        tabs={[{ key: "pend", label: "Pendências", n: conta.pend }, { key: "comp", label: "Empenhos e reservas", n: conta.comp }, { key: "mov", label: "Movimentos", n: conta.mov }]} />}

      {/* Campos do DS (SearchInput, Select, DatePicker, Checkbox), como Manufacturing/Produção.
          O Select do DS é o <select> nativo: a lista aberta é desenhada pelo navegador. */}
      <div className="estm-ferr">
        {SearchInput && <div className="estm-f larga"><SearchInput label="Buscar" value={busca} onChange={(e) => setBusca(e.target.value)} placeholder="Produto, SKU, documento, código do fornecedor ou usuário" /></div>}
        {Select && <div className="estm-f"><Select label="Tipo" value={fTipo} onChange={(e) => setFTipo(e.target.value)} options={TIPOS_DA_ABA[vista].map((o) => ({ value: o[0], label: o[1] }))} /></div>}
        {Select && <div className="estm-f"><Select label="Produto" value={fProd} onChange={(e) => setFProd(e.target.value)} options={[{ value: "", label: "Todos os produtos" }, ...produtos.map((p) => ({ value: p.sku, label: p.nome }))]} /></div>}
        {Select && <div className="estm-f"><Select label="Local" value={fLocal} onChange={(e) => setFLocal(e.target.value)} options={[{ value: "", label: "Locais permitidos" }, ...[...D.locaisDe(papel), ...Object.keys(LOC_EXTRA)].map((k) => ({ value: k, label: nomeLocal(k) }))]} /></div>}
        {Select && <div className="estm-f"><Select label="Situação" value={fSit} onChange={(e) => setFSit(e.target.value)} options={[{ value: "", label: "Todas" }, ...SIT_DA_ABA[vista].map((x) => ({ value: x, label: SIT[x][0] }))]} /></div>}
        {vista === "pend" && Checkbox && <div className="estm-f chk"><Checkbox checked={soComigo} onChange={setSoComigo} label="Só comigo" /></div>}
      </div>
      <div className="estm-ferr" role="group" aria-label="Período">
        {Select && <div className="estm-f"><Select label="Filtrar pela data" value={fData} onChange={(e) => setFData(e.target.value)} options={[{ value: "sol", label: "da solicitação" }, { value: "mov", label: "do movimento" }]} /></div>}
        {DatePicker && <div className="estm-f data"><DatePicker label="De" value={fDe || null} max={fAte || undefined} onChange={(d) => setFDe(d ? D.iso(d) : "")} /></div>}
        {DatePicker && <div className="estm-f data"><DatePicker label="Até" value={fAte || null} min={fDe || undefined} onChange={(d) => setFAte(d ? D.iso(d) : "")} /></div>}
        {(fDe || fAte) && Button && <div className="estm-f chk"><Button variant="ghost" size="sm" onClick={() => { setFDe(""); setFAte(""); }}>Limpar período</Button></div>}
      </div>

      {fProd && <FaixaProduto st={st} sku={fProd} limpar={() => setFProd("")} />}

      <div className="est-tbl">
        {DataTablePro && linhasTab.length
          ? <DataTablePro key={vista} columns={colunas} rows={linhasTab} height={56 + Math.max(1, linhasTab.length) * (dense ? 50 : 58)}
              density={dense ? "compact" : "comfortable"} selectable={marcavel} onSelectionChange={setSel}
              onRowClick={(r) => setAberto(r.id)} defaultSort={{ key: vista === "mov" ? "mov" : "sol", dir: "desc" }} />
          : EmptyState && <EmptyState variant="no-results" title="Nada nesta visão com estes filtros" description="Limpe a busca ou troque o tipo e a situação." />}
      </div>
      <div className="est-rodape">
        <span className="est-tb-info">{lista.length} {lista.length === 1 ? "linha" : "linhas"} · só os locais permitidos a você · clique na linha para ver o detalhe e no material para filtrar{marcavel ? " · marque várias para aprovar em lote" : ""}</span>
      </div>

      {Alert && vista === "pend" &&
        <Alert tone="info" title="A nota fiscal também passa por aqui">
          Item da nota que não casou com o catálogo vira pendência de vínculo; unidade diferente da do estoque (rolo × m², kg × m²) vira pendência de conversão. Só depois de o responsável ligar o item, informar o fator e aprovar é que a quantidade entra no estoque, na unidade do estoque e com o custo da nota.
        </Alert>}

      {marcavel && selecionadas.length > 0 &&
        <BarraLote sel={selecionadas} linhas={st.linhas} aprova={aprova} onAprovar={aprovar} onLimpar={() => setSel([])} />}

      {aberta &&
        <Gaveta l={aberta} st={st} aprova={aprova} editar={editar} onAprovar={aprovar} onRecusar={recusar} onLiberar={liberar}
          onFechar={() => setAberto(null)} verProduto={(sku) => { setFProd(sku); setAberto(null); }} aviso={(m) => aviso(m, "ok")} />}
    </div>
  );
}

window.EstMov = { inicial, linhaDeAjuste, linhaDeContagem, linhaDeTransf, AbaMovimentacao, PENDENTE };
})();
