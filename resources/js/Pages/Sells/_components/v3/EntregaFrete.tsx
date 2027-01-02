/**
 * EntregaFrete — onda 2 do preview `/sells/create-v3` (CU-SELL-11).
 *
 * Porte de `prototipo-ui/cowork/Felipe/venda-v3/sells-entrega.jsx` (âncora declarada em
 * `CreateV3.charter.md::related_prototype`). O domínio mora em `entrega-dominio.ts`.
 *
 * ⚠️ POR QUE ESTA ONDA MERECE LEITURA ANTES DE MEXER
 * Isto é a dívida **D-6** do `SDD-tela-venda-v1.0.md`: `CU-SELL-11` (frete/entrega
 * estruturado) está `[must]` e 🟡 parcial porque a tentativa anterior — PR #2104 —
 * foi REVERTIDA (#2107) por regressão reportada por cliente ~30 min após o merge.
 * Incidente: `memory/sessions/2026-06-02-incidente-revert-pr2-sells-endereco.md`.
 *
 * As três causas-raiz suspeitas daquele incidente, e por que nenhuma alcança este arquivo:
 *   1. `ContactController@getCustomers` passou a fazer `->with(['addresses'])` num endpoint
 *      COMPARTILHADO com o Blade → aqui não há backend nem fetch: a cena vem estática.
 *   2. `shipping_address` não persistia → com a gravação ligada, o transporte vai no payload do
 *      `/pos` e o store grava nas colunas que `transactions` já tinha (UC-V413).
 *   3. O cliente não achava o frete na tela viva → esta NÃO é a tela viva.
 * A lição registrada foi "refazer só após smoke real"; um preview que não grava é
 * exatamente onde esse ensaio acontece sem risco ao cliente.
 *
 * ⚠️ TIER 0 — VALOR: **não calcula dinheiro**. O `frete` é state da Page e segue entrando
 * no total pela cadeia que já existia, intocada. O único derivado aqui é peso (kg).
 *
 * FRONTEIRA (charter): cópia local em `_components/v3/`, sem importar nada de
 * `Sells/Create` nem de `Sells/_components` — é o que `UC-V303` prova a cada PR.
 */

import { useEffect, useMemo, useState, type ReactNode } from 'react';

import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';

import {
  ENDERECO_VAZIO,
  ESPECIES,
  FRETE_CIF,
  FRETE_POR_CONTA,
  MODALIDADES,
  STATUS_REMESSA,
  STATUS_REMESSA_GRAVADO,
  UF_PADRAO,
  UFS,
  codigoModFrete,
  dataParaEnvio,
  filtrarTransportadoras,
  pesoBrutoDosItens,
  pesoLiquidoEstimado,
  semOcorrenciaDeTransporte,
  textoDoEnderecoEntrega,
  type EnderecoEntrega,
  type ItemPesavel,
  type Transportadora,
  type TransporteDaVenda,
} from './entrega-dominio';
import { num, parseBR } from './numeros';
import { Lbl, MoneyInput, Pill } from './primitivos';
import { useCockpit } from './cockpit-portal';

/* ─── campos ─────────────────────────────────────────────────────────────── */

function Campo({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div>
      <Lbl>{label}</Lbl>
      {children}
    </div>
  );
}

function Texto({
  label,
  value,
  onChange,
  placeholder,
  readOnly,
}: {
  label: string;
  value?: string;
  onChange?: (v: string) => void;
  placeholder?: string;
  readOnly?: boolean;
}) {
  return (
    <Campo label={label}>
      <Input
        type="text"
        aria-label={label}
        value={value ?? ''}
        placeholder={placeholder}
        readOnly={readOnly || !onChange}
        onChange={(e) => onChange?.(e.target.value)}
      />
    </Campo>
  );
}

type Opcao = { valor: string; rotulo: string };

/** `SafeSelectItem` e não `SelectItem`: opção com value vazio derruba o render inteiro
 *  do Radix (tela branca) — a lápide de 2026-06-29 está no cabeçalho do componente. */
function Escolha({
  label,
  value,
  onChange,
  options,
}: {
  label: string;
  value?: string;
  onChange?: (v: string) => void;
  /** Texto simples, ou par quando o valor é um id (nomes podem repetir). */
  options: (string | Opcao)[];
}) {
  const cockpit = useCockpit();
  const pares = options.map((o) => (typeof o === 'string' ? { valor: o, rotulo: o } : o));
  return (
    <Campo label={label}>
      <Select value={value ?? pares[0]?.valor} onValueChange={onChange} disabled={!onChange}>
        <SelectTrigger className="w-full" aria-label={label}>
          <SelectValue />
        </SelectTrigger>
        <SelectContent container={cockpit}>
          {pares.map((o) => (
            <SafeSelectItem key={o.valor} value={o.valor} className="text-[12.5px]">
              {o.rotulo}
            </SafeSelectItem>
          ))}
        </SelectContent>
      </Select>
    </Campo>
  );
}

function Interruptor({
  id,
  label,
  sublabel,
  checked,
  onChange,
}: {
  id: string;
  label: string;
  sublabel?: string;
  checked: boolean;
  onChange: (v: boolean) => void;
}) {
  return (
    <Inline gap={2} align="center">
      <Checkbox id={id} checked={checked} onCheckedChange={(v) => onChange(v === true)} />
      <label htmlFor={id} className="min-w-0 cursor-pointer">
        <span className="block text-[12px] leading-tight font-medium">{label}</span>
        {sublabel && <span className="block text-[11px] leading-tight text-muted-foreground">{sublabel}</span>}
      </label>
    </Inline>
  );
}

/* ─── estado inicial ─────────────────────────────────────────────────────── */

/** Primeira opção da UF de destino: o campo é opcional e o Select não aceita valor vazio. */
const UF_NAO_INFORMADA = 'Não informada';

/** Mesmo motivo, no entregador. O rótulo é o do protótipo. */
const SEM_ENTREGADOR: Opcao = { valor: 'nenhum', rotulo: '—' };

/**
 * Estado da gaveta ao montar. Sem `inicial`, o padrão de sempre. Com `inicial` (orçamento reaberto,
 * UC-V429), o que a venda gravou: o peso entra como digitado só quando difere da soma dos itens; o
 * endereço gravado é um texto só (`shipping_address`), então volta inteiro no logradouro e regrava
 * igual (`textoDoEnderecoEntrega` só junta as partes preenchidas).
 */
function estadoInicial(
  inicial: TransporteDaVenda | undefined,
  transportadoras: Transportadora[],
  itens: ItemPesavel[],
  gravando: boolean,
) {
  const statusPadrao = gravando ? (STATUS_REMESSA_GRAVADO[0]?.[0] ?? 'Pedido') : (STATUS_REMESSA[0] ?? 'Pendente');
  if (!inicial) {
    return {
      porConta: FRETE_CIF, transp: null as Transportadora | null, uf: UF_PADRAO, pesoManual: false,
      pesoBruto: '0,000', pesoLiquido: '0,000', outroEndereco: false, placa: '', qtdVolumes: '1',
      especie: ESPECIES[0] ?? 'Caixa', numeracao: '1', statusRemessa: statusPadrao, rastreio: '',
      endereco: { ...ENDERECO_VAZIO, uf: UF_PADRAO } as EnderecoEntrega,
      renavam: '', modalidade: 'Rodoviário', ufDestino: '', codigoColeta: '', dataColeta: '',
      rntc: '', marca: '', previsao: '', entregador: '',
    };
  }
  const somado = pesoBrutoDosItens(gravando ? itens.map((l) => ({ ...l, peso: l.peso ?? '0' })) : itens);
  const difere = (a: number, b: number) => Math.abs(a - b) > 0.0005;
  const pesoManual = difere(inicial.pesoBruto, somado) || difere(inicial.pesoLiquido, pesoLiquidoEstimado(somado));
  const comEndereco = inicial.enderecoEntrega !== '' || inicial.recebedor !== '';
  return {
    porConta: FRETE_POR_CONTA.find((o) => codigoModFrete(o) === inicial.modFrete) ?? FRETE_CIF,
    transp: transportadoras.find((t) => inicial.transportadoraId !== null && t.cod === String(inicial.transportadoraId)) ?? null,
    uf: inicial.uf || UF_PADRAO,
    pesoManual,
    pesoBruto: num(inicial.pesoBruto, 3),
    pesoLiquido: num(inicial.pesoLiquido, 3),
    outroEndereco: comEndereco,
    placa: inicial.placa,
    qtdVolumes: String(inicial.qtdVolumes),
    especie: inicial.especie || (ESPECIES[0] ?? 'Caixa'),
    numeracao: inicial.numeracao,
    statusRemessa: STATUS_REMESSA_GRAVADO.find(([, k]) => k === inicial.statusRemessa)?.[0] ?? statusPadrao,
    rastreio: inicial.rastreio,
    endereco: comEndereco
      ? { ...ENDERECO_VAZIO, logradouro: inicial.enderecoEntrega, recebedor: inicial.recebedor }
      : ({ ...ENDERECO_VAZIO, uf: UF_PADRAO } as EnderecoEntrega),
    renavam: inicial.renavam ?? '',
    modalidade: inicial.modalidade || 'Rodoviário',
    ufDestino: inicial.ufDestino ?? '',
    codigoColeta: inicial.codigoColeta ?? '',
    dataColeta: inicial.dataColeta ?? '',
    rntc: inicial.rntc ?? '',
    marca: inicial.marca ?? '',
    previsao: inicial.previsaoEntrega ?? '',
    entregador: inicial.entregadorId ?? '',
  };
}

/* ─── componente ─────────────────────────────────────────────────────────── */

export default function EntregaFrete({
  itens,
  clienteNome,
  enderecoDoCadastro,
  frete,
  onFreteChange,
  transportadoras,
  entregadores = [],
  gravando = false,
  onTransporteChange,
  inicial,
}: {
  itens: ItemPesavel[];
  clienteNome: string;
  enderecoDoCadastro: string;
  frete: string;
  onFreteChange: (v: string) => void;
  transportadoras: Transportadora[];
  /** Usuários da empresa que podem levar a remessa (UC-V435). */
  entregadores?: { id: string; nome: string }[];
  /** Gravação ligada: a tela mostra só o que a venda grava do transporte (UC-V409). */
  gravando?: boolean;
  /** Gravando, recebe o transporte a cada mudança, para ir no payload do `/pos` (UC-V409). */
  onTransporteChange?: (t: TransporteDaVenda) => void;
  /** Orçamento reaberto: o transporte que ele gravou (UC-V429). Sem isto a gaveta abria no padrão
   *  e salvar trocava o gravado pelo padrão. Lido só ao montar. */
  inicial?: TransporteDaVenda;
}) {
  const cockpit = useCockpit();
  const ini = useMemo(() => estadoInicial(inicial, transportadoras, itens, gravando), []); // eslint-disable-line react-hooks/exhaustive-deps
  const [porConta, setPorConta] = useState(ini.porConta);
  const [transp, setTransp] = useState<Transportadora | null>(ini.transp);
  const [consultaAberta, setConsultaAberta] = useState(false);
  const [busca, setBusca] = useState('');
  const [ufVeiculo, setUfVeiculo] = useState(ini.uf);
  const [modalidade, setModalidade] = useState(ini.modalidade);
  /* Complementar (UC-V430): não é da NF-e; gravando, vai na venda. */
  const [renavam, setRenavam] = useState(ini.renavam);
  const [ufDestino, setUfDestino] = useState(ini.ufDestino);
  const [codigoColeta, setCodigoColeta] = useState(ini.codigoColeta);
  const [dataColeta, setDataColeta] = useState(ini.dataColeta);
  /* UC-V434: o cadastro de transportadoras não tem ANTT; gravando, ele se digita na venda. */
  const [rntc, setRntc] = useState(ini.rntc);
  const [marca, setMarca] = useState(ini.marca);
  const [previsao, setPrevisao] = useState(ini.previsao);
  const [entregador, setEntregador] = useState(ini.entregador);
  const [pesoManual, setPesoManual] = useState(ini.pesoManual);
  const [pesoBrutoDigitado, setPesoBrutoDigitado] = useState(ini.pesoBruto);
  const [pesoLiqDigitado, setPesoLiqDigitado] = useState(ini.pesoLiquido);
  const [outroEndereco, setOutroEndereco] = useState(ini.outroEndereco);
  const [placa, setPlaca] = useState(ini.placa);
  const [qtdVolumes, setQtdVolumes] = useState(ini.qtdVolumes);
  const [especie, setEspecie] = useState(ini.especie);
  const [numeracao, setNumeracao] = useState(ini.numeracao);
  const [statusRemessa, setStatusRemessa] = useState(ini.statusRemessa);
  const [rastreio, setRastreio] = useState(ini.rastreio);
  const [endereco, setEndereco] = useState<EnderecoEntrega>(ini.endereco);
  const campoEndereco = (k: keyof EnderecoEntrega) => (v: string) => setEndereco((e) => ({ ...e, [k]: v }));

  const semTransporte = semOcorrenciaDeTransporte(porConta);

  /* UC-V435. Sem transporte não há entregador, salvo o que outra tela gravou (Remessas): a venda que
     já veio "sem ocorrência" fica com o dela, porque aqui o campo nem aparece para o operador. */
  const entregadorDaVenda = !semTransporte ? entregador : inicial?.modFrete === 9 ? (inicial.entregadorId ?? '') : '';
  const opcoesEntregador = useMemo(() => {
    const lista = entregadores.map((e) => ({ valor: e.id, rotulo: e.nome }));
    const gravado = inicial?.entregadorId ?? '';
    if (gravado !== '' && !lista.some((o) => o.valor === gravado)) {
      lista.push({ valor: gravado, rotulo: inicial?.entregadorNome || 'Usuário fora da lista' });
    }
    return [SEM_ENTREGADOR, ...lista];
  }, [entregadores, inicial]);

  /* derivados — nunca em estado */
  /* Gravando, item sem peso cadastrado conta zero: o peso vai para a venda, e massa presumida
     por unidade (o padrão da cena) seria dado inventado gravado. */
  const pesoSomado = useMemo(
    () => pesoBrutoDosItens(gravando ? itens.map((l) => ({ ...l, peso: l.peso ?? '0' })) : itens),
    [itens, gravando],
  );
  const pesoBruto = pesoManual ? parseBR(pesoBrutoDigitado) : pesoSomado;
  const pesoLiquido = pesoManual ? parseBR(pesoLiqDigitado) : pesoLiquidoEstimado(pesoSomado);
  const encontradas = useMemo(() => filtrarTransportadoras(transportadoras, busca), [transportadoras, busca]);

  /* Gravando, o transporte sobe para a Page a cada mudança e vai no payload (UC-V409). */
  useEffect(() => {
    if (!gravando || !onTransporteChange) return;
    const chaveStatus = STATUS_REMESSA_GRAVADO.find(([r]) => r === statusRemessa)?.[1] ?? '';
    onTransporteChange({
      modFrete: codigoModFrete(porConta),
      transportadoraId: transp && /^\d+$/.test(transp.cod) ? Number(transp.cod) : null,
      placa: placa.trim().toUpperCase(),
      uf: ufVeiculo,
      qtdVolumes: Math.max(0, Math.trunc(parseBR(qtdVolumes))),
      numeracao: numeracao.trim(),
      especie,
      pesoBruto,
      pesoLiquido,
      statusRemessa: chaveStatus,
      rastreio: rastreio.trim(),
      enderecoEntrega: outroEndereco ? textoDoEnderecoEntrega(endereco) : '',
      recebedor: outroEndereco ? endereco.recebedor.trim() : '',
      renavam,
      modalidade,
      ufDestino,
      codigoColeta,
      dataColeta,
      rntc,
      marca,
      previsaoEntrega: previsao,
      entregadorId: entregadorDaVenda,
    });
  }, [gravando, onTransporteChange, porConta, transp, placa, ufVeiculo, qtdVolumes, numeracao, especie,
    pesoBruto, pesoLiquido, statusRemessa, rastreio, outroEndereco, endereco,
    renavam, modalidade, ufDestino, codigoColeta, dataColeta, rntc, marca, previsao,
    entregadorDaVenda]);

  const trazer = (t: Transportadora | null) => {
    setTransp(t);
    if (t) {
      setUfVeiculo(t.uf);
      setModalidade(t.modal);
      if (t.placa) setPlaca(t.placa);
      if (t.antt && t.antt !== '—') setRntc(t.antt);
    }
  };

  const escolher = (t: Transportadora) => {
    trazer(t);
    setConsultaAberta(false);
    setBusca('');
  };

  return (
    /* F2 com o cursor nesta gaveta é a transportadora; fora dela, o cliente (UC-V479). */
    <Stack
      gap={4}
      onKeyDown={(e) => {
        if (e.key !== 'F2' || consultaAberta) return;
        e.preventDefault();
        setConsultaAberta(true);
      }}
    >
      {/* ─── Frete e transporte ─────────────────────────────────────────── */}
      <div>
        <Inline gap={2} align="center" className="mb-3 flex-wrap">
          <Lbl className="mb-0">Frete e transporte</Lbl>
          <span className="text-[11.5px] leading-tight text-muted-foreground">
            o <b>valor</b> do frete fica no fechamento, à direita
          </span>
        </Inline>

        <Grid gap={3} className="sm:grid-cols-2">
          <Escolha label="Frete por conta" value={porConta} onChange={setPorConta} options={FRETE_POR_CONTA} />
          <MoneyInput label="Valor do frete (entra no total)" value={frete} onChange={onFreteChange} />
        </Grid>

        {semTransporte ? (
          <div className="mt-3 rounded-lg border border-info/30 bg-info-soft px-3 py-2">
            <b className="block text-[12.5px] leading-tight text-info-fg">Sem ocorrência de transporte</b>
            <span className="block text-[11.5px] leading-snug text-muted-foreground">
              O cliente retira no balcão — a NF-e sai sem grupo de transporte e nenhum campo de volume é exigido.
            </span>
          </div>
        ) : (
          <Stack gap={3} className="mt-3">
            {/* transportadora */}
            <Inline gap={3} align="end" className="flex-wrap">
              <div className="w-[104px] flex-none">
                <Texto
                  label="Código"
                  value={transp?.cod ?? ''}
                  placeholder="000"
                  onChange={(v) => trazer(transportadoras.find((t) => t.cod === v) ?? null)}
                />
              </div>
              <div className="min-w-[240px] flex-1">
                <Texto
                  label="Nome / razão social da transportadora"
                  value={transp?.nome ?? ''}
                  placeholder="Digite o código, ou consulte o cadastro →"
                  readOnly
                />
              </div>
              <Button type="button" variant="outline" size="sm" onClick={() => setConsultaAberta(true)}>
                Consultar cadastro… F2
              </Button>
              {transp && (
                <Inline gap={2} align="center" className="flex-none pb-1">
                  <Pill mono>{transp.doc}</Pill>
                  <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    className="size-6"
                    title="Limpar transportadora"
                    onClick={() => trazer(null)}
                  >
                    ×
                  </Button>
                </Inline>
              )}
            </Inline>

            {/* veículo */}
            <Grid gap={3} className="sm:grid-cols-3 lg:grid-cols-4">
              <Texto label="Placa do veículo" value={placa} onChange={setPlaca} placeholder="ABC1D23" />
              <Escolha label="UF do veículo" value={ufVeiculo} onChange={setUfVeiculo} options={UFS} />
              <Texto label="Renavam" value={renavam} onChange={setRenavam} placeholder="00000000000" />
              {gravando ? (
                <Texto label="ANTT / RNTRC" value={rntc} onChange={setRntc} placeholder="sem registro" />
              ) : (
                <Texto label="ANTT / RNTRC" value={transp?.antt ?? ''} placeholder="sem registro" readOnly />
              )}
              <Escolha label="Modalidade" value={modalidade} onChange={setModalidade} options={MODALIDADES} />
              <Escolha
                label="UF de destino do transporte"
                value={ufDestino || UF_NAO_INFORMADA}
                onChange={(v) => setUfDestino(v === UF_NAO_INFORMADA ? '' : v)}
                options={[UF_NAO_INFORMADA, ...UFS]}
              />
            </Grid>

            {/* volumes */}
            <div className="rounded-lg border border-border bg-muted/40 p-3">
              <Inline gap={3} align="center" className="mb-3 flex-wrap">
                <Lbl className="mb-0">Volumes</Lbl>
                <span className="ml-auto">
                  <Interruptor
                    id="v3-peso-manual"
                    label="Informar peso manualmente"
                    sublabel={`Somado dos itens: ${num(pesoSomado, 3)} kg`}
                    checked={pesoManual}
                    onChange={setPesoManual}
                  />
                </span>
              </Inline>
              <Grid gap={3} className="sm:grid-cols-2 lg:grid-cols-4">
                <Texto label="Quantidade de volumes" value={qtdVolumes} onChange={setQtdVolumes} />
                <Escolha label="Espécie" value={especie} onChange={setEspecie} options={ESPECIES} />
                <Texto label="Marca" value={marca} onChange={setMarca} placeholder="Sem marca" />
                <Texto label="Numeração dos volumes" value={numeracao} onChange={setNumeracao} />
                <Texto
                  label="Peso bruto (kg)"
                  value={pesoManual ? pesoBrutoDigitado : num(pesoBruto, 3)}
                  onChange={pesoManual ? setPesoBrutoDigitado : undefined}
                  readOnly={!pesoManual}
                />
                <Texto
                  label="Peso líquido (kg)"
                  value={pesoManual ? pesoLiqDigitado : num(pesoLiquido, 3)}
                  onChange={pesoManual ? setPesoLiqDigitado : undefined}
                  readOnly={!pesoManual}
                />
                <Texto label="Código de coleta" value={codigoColeta} onChange={setCodigoColeta} placeholder="—" />
                <Texto label="Data da coleta" value={dataColeta} onChange={setDataColeta} placeholder="dd/mm/aaaa" />
              </Grid>
              <p className="mt-2 text-[11px] leading-snug text-muted-foreground">
                {pesoManual
                  ? 'Digitado — ignora o peso cadastrado dos itens.'
                  : 'Calculado pelo peso cadastrado de cada item; item sem peso entra como zero.'}
              </p>
              {dataColeta.trim() !== '' && dataParaEnvio(dataColeta) === '' && (
                <p role="alert" className="mt-1 text-[11px] leading-snug text-destructive">
                  Data da coleta inválida: use dd/mm/aaaa. Assim ela não é gravada.
                </p>
              )}
            </div>

            {/* remessa */}
            <Grid gap={3} className="sm:grid-cols-2 lg:grid-cols-4">
              <Escolha
                label="Status da remessa"
                value={statusRemessa}
                onChange={setStatusRemessa}
                options={gravando ? STATUS_REMESSA_GRAVADO.map(([r]) => r) : STATUS_REMESSA}
              />
              <Escolha
                label="Entregador"
                value={entregador || SEM_ENTREGADOR.valor}
                onChange={(v) => setEntregador(v === SEM_ENTREGADOR.valor ? '' : v)}
                options={opcoesEntregador}
              />
              <Texto label="Previsão de entrega" value={previsao} onChange={setPrevisao} placeholder="dd/mm/aaaa" />
              <Texto
                label="Rastreio / conhecimento"
                value={rastreio}
                onChange={setRastreio}
                placeholder="CT-e ou código de rastreio"
              />
            </Grid>

            {previsao.trim() !== '' && dataParaEnvio(previsao) === '' && (
              <p role="alert" className="text-[11px] leading-snug text-destructive">
                Previsão de entrega inválida: use dd/mm/aaaa. Assim ela não é gravada.
              </p>
            )}
          </Stack>
        )}
      </div>

      {/* ─── Endereço de entrega ────────────────────────────────────────── */}
        <div className="border-t border-border pt-4">
          <Inline gap={3} align="center" className="mb-3 flex-wrap">
            <Lbl className="mb-0">Endereço de entrega</Lbl>
            <Interruptor
              id="v3-outro-endereco"
              label="Entregar em outro endereço"
              sublabel="Vazio = usa o endereço do cadastro do cliente"
              checked={outroEndereco}
              onChange={setOutroEndereco}
            />
          </Inline>

          {!outroEndereco ? (
            <Inline gap={3} align="center" className="rounded-lg border border-primary/25 bg-primary/10 p-3">
              <div className="min-w-0">
                <b className="block text-[13.5px] leading-snug">{clienteNome}</b>
                <span className="block text-[12.5px] leading-snug text-muted-foreground">{enderecoDoCadastro}</span>
              </div>
              <span className="ml-auto flex-none">
                <Pill tom="info">do cadastro</Pill>
              </span>
            </Inline>
          ) : (
            <Grid gap={3} className="sm:grid-cols-2 lg:grid-cols-4">
              <Texto label="Cód. cidade (IBGE)" value={endereco.ibge} onChange={campoEndereco('ibge')} placeholder="4209102" />
              <Texto label="Cidade" value={endereco.cidade} onChange={campoEndereco('cidade')} placeholder="Joinville" />
              <Escolha label="UF" value={endereco.uf} onChange={campoEndereco('uf')} options={UFS} />
              <Texto label="CEP" value={endereco.cep} onChange={campoEndereco('cep')} placeholder="89201-601" />
              <Texto label="Logradouro" value={endereco.logradouro} onChange={campoEndereco('logradouro')} placeholder="Rua, avenida, rodovia…" />
              <Texto label="Número" value={endereco.numero} onChange={campoEndereco('numero')} placeholder="1400" />
              <Texto label="Bairro" value={endereco.bairro} onChange={campoEndereco('bairro')} placeholder="Centro" />
              <Texto label="Complemento" value={endereco.complemento} onChange={campoEndereco('complemento')} placeholder="Galpão 2, fundos" />
              <Texto label="Nome do recebedor" value={endereco.recebedor} onChange={campoEndereco('recebedor')} placeholder="Quem recebe na obra" />
              <Texto label="Telefone" value={endereco.telefone} onChange={campoEndereco('telefone')} placeholder="(47) 9…" />
              <Texto label="E-mail" value={endereco.email} onChange={campoEndereco('email')} placeholder="obra@cliente.com.br" />
              <Texto label="Inscrição estadual" value={endereco.ie} onChange={campoEndereco('ie')} placeholder="Isento" />
            </Grid>
          )}
        </div>

      {/* ─── consulta de transportadoras ────────────────────────────────── */}
      <Dialog open={consultaAberta} onOpenChange={setConsultaAberta}>
        <DialogContent container={cockpit} className="venda-v3 max-h-[80vh] sm:max-w-[880px]">
          <DialogHeader>
            <DialogTitle>Consulta de transportadoras</DialogTitle>
          </DialogHeader>

          <Input
            autoFocus
            value={busca}
            onChange={(e) => setBusca(e.target.value)}
            placeholder="Buscar por razão social, CNPJ, cidade ou código…"
          />

          <div className="min-h-0 flex-1 overflow-auto">
            <table className="w-full text-[12.5px]">
              <thead className="sticky top-0 bg-muted/60 text-left text-[11px] tracking-wide text-muted-foreground uppercase">
                <tr>
                  <th className="px-3 py-2 font-medium">Código</th>
                  <th className="px-3 py-2 font-medium">Razão social</th>
                  <th className="px-3 py-2 font-medium">CNPJ</th>
                  <th className="px-3 py-2 font-medium">Cidade / UF</th>
                  <th className="px-3 py-2 font-medium">Modalidade</th>
                </tr>
              </thead>
              <tbody>
                {encontradas.map((t) => (
                  <tr key={t.cod} className={transp?.cod === t.cod ? 'bg-primary/10' : undefined}>
                    {/* a linha inteira é clicável, mas quem recebe o clique é um <button>
                        de verdade — div com onClick não é alcançável por teclado, e o
                        `a11y:check` reprova com razão. */}
                    <td colSpan={5} className="border-t border-border p-0">
                      <Grid asChild gap={2} className="grid-cols-[80px_1fr_150px_140px_120px] items-center">
                        <button
                          type="button"
                          onClick={() => escolher(t)}
                          className="w-full px-3 py-2 text-left hover:bg-muted/50"
                        >
                          <span className="font-mono">{t.cod}</span>
                          <span className="min-w-0">
                            <span className="block truncate font-medium">{t.nome}</span>
                            <span className="block text-[11px] text-muted-foreground">placa {t.placa}</span>
                          </span>
                          <span className="font-mono">{t.doc}</span>
                          <span>
                            {t.cidade}/{t.uf}
                          </span>
                          <span>
                            <Pill>{t.modal}</Pill>
                          </span>
                        </button>
                      </Grid>
                    </td>
                  </tr>
                ))}
                {encontradas.length === 0 && (
                  <tr>
                    <td colSpan={5} className="px-3 py-6 text-center text-muted-foreground">
                      Nenhuma transportadora encontrada para “{busca}”.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>

          <DialogFooter className="sm:justify-start">
            <span className="text-[11.5px] text-muted-foreground">{transportadoras.length} cadastros ativos</span>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </Stack>
  );
}
