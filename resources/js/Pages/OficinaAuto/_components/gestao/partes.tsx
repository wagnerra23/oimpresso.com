// As partes da Gestão. Cada uma só é montada (e só lê) quando a aba dela abre e a função está ligada.
import { Link } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { cn } from '@/Lib/utils';
import { pedir } from '../recursos/api';
import type { Acao, Campo, Valores } from '../recursos/campos';
import type { Opcao } from '../recursos/EscolhaRemota';
import { dia, duracao, reais, type Recurso } from '../recursos/tipos';
import Lista, { ParteCarregando, Parte, Tabela } from './Lista';
import { mesesAte } from './meses';
import RelatorioDaFrota from '../automacao/RelatorioDaFrota';
import { useLeitura } from './useLeitura';

export interface Contexto {
  on: (r: Recurso) => boolean;
  gerente: boolean;
  veValores: boolean;
  veUnidades: boolean;
  hoje: string;
  abrir: (a: Acao) => void;
  /** Sobe depois de cada ação feita: as listas releem. */
  vez: number;
}

const LinkDaOs = ({ os }: { os: number }) => <Link href={`/oficina-auto/ordens-servico/${os}`} className="font-medium underline-offset-2 hover:underline">#{os}</Link>;
const pct = (v: number | null): string => (v === null ? '' : `${v.toLocaleString('pt-BR')}%`);
const numero = (v: unknown): number | null => (v === null || v === undefined || v === '' ? null : Number(v));

// ---- Hoje ------------------------------------------------------------------------------------------------

function FilaDaRecepcao({ c }: { c: Contexto }) {
  const { dados, erro, reler } = useLeitura<{ fila: Record<string, Array<{ os: number; placa: string | null; cliente: string | null; espera_min: number }>> }>(`fila?v=${c.vez}`);
  const linhas = Object.entries(Array.isArray(dados?.fila) ? {} : (dados?.fila ?? {})).flatMap(([consultor, os]) => os.map((o) => ({ ...o, consultor })));
  return (
    <Parte titulo="Esperando na recepção" nota="Na ordem de chegada.">
      {dados === null || erro ? <ParteCarregando erro={erro} reler={reler} /> : (
        <Tabela rotulo="Esperando na recepção" linhas={linhas.sort((a, b) => b.espera_min - a.espera_min)} chave={(l) => l.os} vazio="Ninguém esperando."
          colunas={[{ titulo: 'OS', valor: (l) => <LinkDaOs os={l.os} /> }, { titulo: 'Placa', valor: (l) => l.placa }, { titulo: 'Cliente', valor: (l) => l.cliente }, { titulo: 'Consultor', valor: (l) => l.consultor }, { titulo: 'Espera', numero: true, valor: (l) => (l.espera_min >= 1440 ? `${Math.floor(l.espera_min / 1440)} dias` : duracao(l.espera_min)) }]} />
      )}
    </Parte>
  );
}

function ServicosAcimaDoTempo({ c }: { c: Contexto }) {
  const { dados, erro, reler } = useLeitura<{ tempos: Array<{ item: number; os: number; placa: string | null; descricao: string; previsto: number; feito: number; estourou: boolean; rodando: boolean }> }>(`tempos?v=${c.vez}`);
  return (
    <Parte titulo="Serviços acima do tempo">
      {dados === null || erro ? <ParteCarregando erro={erro} reler={reler} /> : (
        <Tabela rotulo="Serviços acima do tempo" linhas={dados.tempos.filter((t) => t.estourou)} chave={(l) => l.item} vazio="Todos dentro do previsto."
          colunas={[{ titulo: 'Serviço', valor: (l) => l.descricao }, { titulo: 'OS', valor: (l) => <LinkDaOs os={l.os} /> }, { titulo: 'Placa', valor: (l) => l.placa }, { titulo: 'Previsto', numero: true, valor: (l) => duracao(l.previsto) }, { titulo: 'Feito', numero: true, valor: (l) => <span className="font-medium text-warning-fg">{duracao(l.feito)}</span> }]} />
      )}
    </Parte>
  );
}

interface Encomenda { item_id: number; os: number; descricao: string; quantidade: number | string; previsto_para: string | null; fornecedor: string | null; placa: string | null; atrasada: boolean }
const Encomendas = ({ c, soAtrasadas }: { c: Contexto; soAtrasadas?: boolean }) => (
  <Lista<Encomenda> titulo={soAtrasadas ? 'Peças e serviços de fora atrasados' : 'Encomendas e serviços de fora'} url={`encomendas?v=${c.vez}${soAtrasadas ? '&atrasadas=1' : ''}`} chaveDados="encomendas" chave={(l) => l.item_id}
    vazio={soAtrasadas ? 'Nada atrasado.' : 'Nada encomendado.'}
    colunas={[{ titulo: 'O quê', valor: (l) => l.descricao }, { titulo: 'Fornecedor', valor: (l) => l.fornecedor ?? 'Não informado' }, { titulo: 'OS', valor: (l) => <LinkDaOs os={l.os} /> }, { titulo: 'Placa', valor: (l) => l.placa },
      { titulo: 'Chega em', numero: true, valor: (l) => <span className={cn(l.atrasada && 'font-medium text-warning-fg')}>{l.previsto_para ? dia(l.previsto_para) : 'Sem data'}</span> }]} />
);

export function Hoje({ c }: { c: Contexto }) {
  return (
    <>
      {c.on('equipe') ? <FilaDaRecepcao c={c} /> : null}
      {c.on('frota') ? (
        <Lista<{ id: number; created_at: string; vehicle_id: number; dados: { texto?: string; quem?: string } }> titulo="Defeitos contados pelos motoristas" url={`relatos?v=${c.vez}`} chaveDados="relatos" chave={(l) => l.id} vazio="Nenhum relato esperando."
          colunas={[{ titulo: 'Relato', valor: (l) => l.dados.texto }, { titulo: 'Quem', valor: (l) => l.dados.quem }, { titulo: 'Dia', numero: true, valor: (l) => dia(l.created_at) }]}
          acoes={(l) => <Button size="sm" variant="outline" onClick={() => c.abrir({ titulo: 'Abrir OS deste relato?', descricao: l.dados.texto, confirmar: 'Abrir OS', url: `relatos/${l.id}/os` })}>Abrir OS</Button>} />
      ) : null}
      {c.on('entrega') ? (
        <Lista<{ os: number; placa: string | null; cliente: string | null; mobile: string | null; completed_at: string; dias: number }> titulo="Prontos que ninguém retirou" url={`carros-parados?v=${c.vez}`} chaveDados="parados" chave={(l) => l.os} vazio="Nenhum carro parado."
          colunas={[{ titulo: 'Placa', valor: (l) => l.placa }, { titulo: 'Cliente', valor: (l) => l.cliente }, { titulo: 'Telefone', valor: (l) => l.mobile }, { titulo: 'OS', valor: (l) => <LinkDaOs os={l.os} /> }, { titulo: 'Parado há', numero: true, valor: (l) => `${l.dias} dias` }]} />
      ) : null}
      {c.on('pecas') ? <Encomendas c={c} soAtrasadas /> : null}
      {c.on('equipe') ? <ServicosAcimaDoTempo c={c} /> : null}
      {c.on('frota') ? <PlanosVencidos c={c} /> : null}
    </>
  );
}

interface Plano { plano: number; vehicle_id: number; placa: string | null; descricao: string; intervalo: string; vencido: string | null }

/** Todos os planos da frota, os vencidos primeiro: quem cria um plano precisa vê-lo antes de vencer. */
const Planos = ({ c }: { c: Contexto }) => (
  <Lista<Plano> titulo="Planos de manutenção" url={`planos?v=${c.vez}`} chaveDados="planos" chave={(l) => l.plano} vazio="Nenhum plano. Crie o primeiro abaixo."
    colunas={[{ titulo: 'Placa', valor: (l) => <Link href={`/oficina-auto/veiculos/${l.vehicle_id}`} className="font-medium underline-offset-2 hover:underline">{l.placa}</Link> }, { titulo: 'O que fazer', valor: (l) => l.descricao }, { titulo: 'A cada', valor: (l) => l.intervalo },
      { titulo: 'Situação', valor: (l) => (l.vencido ? <span className="text-destructive-fg">Vencido: {l.vencido}</span> : 'Em dia') }]}
    acoes={(l) => <Button size="sm" variant="ghost" onClick={() => c.abrir({ titulo: 'Tirar o plano da lista?', descricao: `"${l.descricao}" do veículo ${l.placa ?? ''} para de avisar. O que já foi feito continua na ficha.`, confirmar: 'Tirar plano', url: `planos/${l.plano}/parar`, campos: [] })}>Tirar</Button>} />
);

const PlanosVencidos = ({ c }: { c: Contexto }) => (
  <Lista<{ plano: number; vehicle_id: number; placa: string | null; descricao: string; motivo: string }> titulo="Manutenção vencida" url={`planos-vencidos?v=${c.vez}`} chaveDados="vencidos" chave={(l) => l.plano} vazio="Nenhum plano vencido."
    colunas={[{ titulo: 'Placa', valor: (l) => <Link href={`/oficina-auto/veiculos/${l.vehicle_id}`} className="font-medium underline-offset-2 hover:underline">{l.placa}</Link> }, { titulo: 'O que fazer', valor: (l) => l.descricao }, { titulo: 'Por quê', valor: (l) => l.motivo }]} />
);

// ---- Peças -----------------------------------------------------------------------------------------------

function PrecoSugerido() {
  const [custo, setCusto] = useState(0);
  const [preco, setPreco] = useState<number | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const calcular = async () => {
    setOcupado(true);
    try { setPreco((await pedir<{ preco: number }>(`preco-sugerido?custo=${custo}`)).preco); }
    catch (e) { toast.error(e instanceof Error ? e.message : 'Não foi possível calcular.'); }
    finally { setOcupado(false); }
  };
  return (
    <Parte titulo="Preço sugerido" nota="Pela margem da faixa de custo, definida em Ajustes.">
      <Inline align="end" gap={3} wrap>
        <Stack gap={1} className="w-40"><Label htmlFor="gestao-custo">Custo da peça</Label><NumericInputPtBR id="gestao-custo" value={custo} onChange={(v) => { setCusto(v); setPreco(null); }} className="tabular-nums" /></Stack>
        <Button type="button" variant="outline" disabled={custo <= 0 || ocupado} onClick={() => void calcular()}>Calcular</Button>
        {preco !== null ? <p role="status" className="pb-1.5 text-sm text-foreground">Venda por <b className="text-base font-semibold tabular-nums">{reais(preco)}</b></p> : null}
      </Inline>
    </Parte>
  );
}

const RESIDUOS = { oleo: 'Óleo usado', filtro: 'Filtros', estopa: 'Estopa', bateria: 'Bateria', pneu: 'Pneu', outro: 'Outro' } as const;
const UNIDADES = { litro: 'litros', quilo: 'quilos', unidade: 'unidades' } as const;

interface CascoComFornecedor {
  item_id: number; os: number; descricao: string; fornecedor: string | null;
  conosco_qtd: number; conosco: number; voltou_qtd: number; recusado_qtd: number; recebido: number; recusado: number; deve: number;
}

/** Função `casco_fornecedor`: o que ainda está na oficina, o que o fornecedor deve, o que pagou e o que não aceitou. */
function CascosComOFornecedor({ c }: { c: Contexto }) {
  const url = (l: CascoComFornecedor) => `ordens-servico/${l.os}/items/${l.item_id}/casco`;
  return (
    <Lista<CascoComFornecedor> titulo="Cascos com o fornecedor" url={`cascos?v=${c.vez}`} chaveDados="cascos" chave={(l) => l.item_id} vazio="Nenhum casco para devolver nem crédito para receber."
      colunas={[{ titulo: 'Peça', valor: (l) => l.descricao }, { titulo: 'Fornecedor', valor: (l) => l.fornecedor ?? 'Não informado' }, { titulo: 'OS', valor: (l) => <LinkDaOs os={l.os} /> },
        { titulo: 'Falta devolver', numero: true, valor: (l) => reais(l.conosco) }, { titulo: 'Fornecedor deve', numero: true, valor: (l) => reais(l.deve) },
        { titulo: 'Já pagou', numero: true, valor: (l) => reais(l.recebido) }, { titulo: 'Recusou', numero: true, valor: (l) => reais(l.recusado) }]}
      acoes={(l) => (
        <Inline gap={2} wrap>
          {l.conosco_qtd > 0 ? <Button size="sm" variant="outline" onClick={() => c.abrir({ titulo: 'O casco voltou para o fornecedor?', descricao: l.descricao, confirmar: 'Marcar como devolvido', url: url(l), campos: [{ nome: 'quantidade', rotulo: 'Quantos cascos', tipo: 'decimal', inicial: l.conosco_qtd }] })}>Devolvido</Button> : null}
          {l.deve > 0 ? <Button size="sm" variant="outline" onClick={() => c.abrir({ titulo: 'O fornecedor pagou o casco', descricao: 'Só acompanha o que falta receber. O dinheiro ou o abatimento é lançado no Financeiro.', confirmar: 'Registrar crédito', url: `${url(l)}-credito`,
            campos: [{ nome: 'valor', rotulo: 'Quanto pagou ou abateu', tipo: 'dinheiro', inicial: l.deve, obrigatorio: true }, { nome: 'como', rotulo: 'Como', tipo: 'texto', max: 190 }] })}>Crédito recebido</Button> : null}
          {l.deve > 0 ? <Button size="sm" variant="ghost" onClick={() => c.abrir({ titulo: 'O fornecedor não aceitou o casco', descricao: 'O valor entra no custo desta OS.', confirmar: 'Registrar recusa', url: `${url(l)}-recusado`,
            campos: [{ nome: 'quantidade', rotulo: 'Quantos cascos', tipo: 'decimal', inicial: l.voltou_qtd - l.recusado_qtd, obrigatorio: true }, { nome: 'motivo', rotulo: 'Por quê', tipo: 'texto', obrigatorio: true, max: 190 }] })}>Recusado</Button> : null}
        </Inline>
      )} />
  );
}

export function Pecas({ c }: { c: Contexto }) {
  return (
    <>
      {c.on('pecas') ? <Encomendas c={c} /> : null}
      {c.on('pecas') && c.veValores && c.on('casco_fornecedor') ? <CascosComOFornecedor c={c} /> : null}
      {c.on('pecas') && c.veValores && !c.on('casco_fornecedor') ? (
        <Lista<{ item_id: number; os: number; descricao: string; casco_valor: number | string; fornecedor: string | null }> titulo="Cascos por devolver" url={`cascos?v=${c.vez}`} chaveDados="cascos" chave={(l) => l.item_id} vazio="Nenhum casco pendente."
          colunas={[{ titulo: 'Peça', valor: (l) => l.descricao }, { titulo: 'Fornecedor', valor: (l) => l.fornecedor ?? 'Não informado' }, { titulo: 'OS', valor: (l) => <LinkDaOs os={l.os} /> }, { titulo: 'Valor', numero: true, valor: (l) => reais(l.casco_valor) }]}
          acoes={(l) => <Button size="sm" variant="outline" onClick={() => c.abrir({ titulo: 'O casco voltou para o fornecedor?', descricao: l.descricao, confirmar: 'Marcar como devolvido', url: `ordens-servico/${l.os}/items/${l.item_id}/casco` })}>Devolvido</Button>} />
      ) : null}
      {c.on('pecas') && c.veValores ? <PrecoSugerido /> : null}
      {c.on('entrega') ? (
        <>
          <Lista<{ id: number; created_at: string; dados: { residuo?: keyof typeof RESIDUOS; quantidade?: number; unidade?: keyof typeof UNIDADES; coletor?: string; comprovante?: string } }> titulo="Descarte de óleo e resíduos" url={`residuos?v=${c.vez}`} chaveDados="residuos" chave={(l) => l.id} vazio="Nenhum descarte registrado."
            colunas={[{ titulo: 'Resíduo', valor: (l) => RESIDUOS[l.dados.residuo ?? 'outro'] }, { titulo: 'Quantidade', numero: true, valor: (l) => `${Number(l.dados.quantidade ?? 0).toLocaleString('pt-BR')} ${UNIDADES[l.dados.unidade ?? 'unidade']}` }, { titulo: 'Quem coletou', valor: (l) => l.dados.coletor }, { titulo: 'Comprovante', valor: (l) => l.dados.comprovante ?? '' }, { titulo: 'Dia', numero: true, valor: (l) => dia(l.created_at) }]} />
          <Button type="button" size="sm" variant="outline" className="-mt-5 mb-9" onClick={() => c.abrir({ titulo: 'Registrar descarte', confirmar: 'Registrar', url: 'residuos',
            campos: [
              { nome: 'residuo', rotulo: 'O que foi descartado', tipo: 'lista', obrigatorio: true, opcoes: Object.entries(RESIDUOS).map(([valor, nome]) => ({ valor, nome })) },
              { nome: 'quantidade', rotulo: 'Quantidade', tipo: 'decimal', obrigatorio: true, meia: true },
              { nome: 'unidade', rotulo: 'Medida', tipo: 'lista', obrigatorio: true, meia: true, inicial: 'litro', opcoes: Object.entries(UNIDADES).map(([valor, nome]) => ({ valor, nome })) },
              { nome: 'coletor', rotulo: 'Quem coletou', tipo: 'texto', obrigatorio: true, max: 120 }, { nome: 'comprovante', rotulo: 'Número do comprovante', tipo: 'texto', max: 60 }] })}>Registrar descarte</Button>
        </>
      ) : null}
    </>
  );
}

// ---- Equipe ----------------------------------------------------------------------------------------------

const DIAS = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
interface Turno { user_id: number; nome: string; dias: Array<{ dia_semana: number; inicio: string; fim: string }> }

/** Dias com o mesmo horário numa linha só: "Seg a Sex 08:00 às 18:00, Sáb 08:00 às 12:00". A semana começa na segunda. */
function resumoDoTurno(dias: Turno['dias']): string {
  const ordem = [1, 2, 3, 4, 5, 6, 0];
  const grupos: Array<{ de: number; ate: number; hora: string }> = [];
  ordem.forEach((d, i) => {
    const t = dias.find((x) => x.dia_semana === d);
    if (!t) return;
    const hora = `${t.inicio} às ${t.fim}`;
    const ultimo = grupos.at(-1);
    if (ultimo && ultimo.ate === i - 1 && ultimo.hora === hora) ultimo.ate = i;
    else grupos.push({ de: i, ate: i, hora });
  });
  if (grupos.length === 1 && grupos[0]!.de === 0 && grupos[0]!.ate === 6) return `Todos os dias ${grupos[0]!.hora}`;
  return grupos.map((g) => `${DIAS[ordem[g.de]!]}${g.ate > g.de ? ` a ${DIAS[ordem[g.ate]!]}` : ''} ${g.hora}`).join(', ');
}

/** Cada dia da semana vira "trabalha?" + início + fim; o servidor recebe só os dias marcados. */
function escalaDe(t: Turno): Acao {
  const campos = DIAS.flatMap((nome, d): Campo[] => {
    const atual = t.dias.find((x) => x.dia_semana === d);
    const se = (v: Valores) => v[`d${d}`] === true;
    return [{ nome: `d${d}`, rotulo: nome, tipo: 'sim', inicial: atual !== undefined }, { nome: `i${d}`, rotulo: 'Começa', tipo: 'hora', obrigatorio: true, meia: true, inicial: atual?.inicio ?? '08:00', se }, { nome: `f${d}`, rotulo: 'Termina', tipo: 'hora', obrigatorio: true, meia: true, inicial: atual?.fim ?? '18:00', se }];
  });
  return { titulo: `Turno de ${t.nome}`, descricao: 'Vale para a agenda e para a produtividade.', confirmar: 'Salvar turno', url: `escala/${t.user_id}`, metodo: 'PUT', campos,
    corpo: (v) => ({ dias: DIAS.flatMap((_, d) => (v[`d${d}`] === true ? [{ dia_semana: d, inicio: String(v[`i${d}`]).slice(0, 5), fim: String(v[`f${d}`]).slice(0, 5) }] : [])) }) };
}

function Ocupacao({ linhas, titulo }: { titulo: string; linhas: Array<{ nome: string; ocupado: number; livre: number; pct: number }> }) {
  return (
    <div>
      <h3 className="mb-2 text-sm font-medium text-foreground">{titulo}</h3>
      {linhas.length === 0 ? <p className="text-sm text-muted-foreground">{titulo === 'Boxes' ? 'Cadastre os boxes em Ajustes.' : 'Ninguém com turno neste dia.'}</p> : (
        <ul className="space-y-2.5">
          {linhas.map((l) => (
            <li key={l.nome} className="text-sm">
              <Inline justify="between" gap={3}><span className="min-w-0 truncate text-foreground">{l.nome}</span><span className="shrink-0 text-xs tabular-nums text-muted-foreground">{l.livre > 0 ? `${duracao(l.livre)} livres` : 'cheio'}</span></Inline>
              <div className="mt-1 h-1.5 overflow-hidden rounded-full bg-muted" role="img" aria-label={`${pct(l.pct)} ocupado`}>
                <div className={cn('h-full rounded-full', l.pct > 100 ? 'bg-warning' : 'bg-primary')} style={{ width: `${Math.min(100, l.pct)}%` }} />
              </div>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

export function Equipe({ c }: { c: Contexto }) {
  const [quando, setQuando] = useState(c.hoje);
  const lotacao = useLeitura<{ boxes: Array<{ nome: string; ocupado: number; livre: number; pct: number }>; mecanicos: Array<{ nome: string; ocupado: number; livre: number; pct: number }> }>(`lotacao?dia=${quando}&v=${c.vez}`);
  return (
    <>
      <Parte titulo="Lotação" nota="Pelo que está marcado na agenda." acao={<Stack gap={1}><Label htmlFor="gestao-dia" className="sr-only">Dia</Label><Input id="gestao-dia" type="date" value={quando} onChange={(e) => e.target.value && setQuando(e.target.value)} className="w-40" /></Stack>}>
        {lotacao.dados === null || lotacao.erro ? <ParteCarregando erro={lotacao.erro} reler={lotacao.reler} /> : (
          <Grid fit="md" gap={8} className="rounded-lg border border-border bg-card p-4">
            <Ocupacao titulo="Boxes" linhas={lotacao.dados.boxes} />
            <Ocupacao titulo="Mecânicos" linhas={lotacao.dados.mecanicos} />
          </Grid>
        )}
      </Parte>
      {c.gerente ? (
        <Lista<Turno> titulo="Turnos" url={`escalas?v=${c.vez}`} chaveDados="escalas" chave={(l) => l.user_id} vazio="Nenhum usuário."
          colunas={[{ titulo: 'Pessoa', valor: (l) => l.nome }, { titulo: 'Dias', valor: (l) => (l.dias.length === 0 ? <span className="text-muted-foreground">Sem turno</span> : resumoDoTurno(l.dias)) }]}
          acoes={(l) => <Button size="sm" variant="outline" onClick={() => c.abrir(escalaDe(l))}>Mudar</Button>} />
      ) : null}
    </>
  );
}

// ---- Frota -----------------------------------------------------------------------------------------------

interface Contrato { contact_id: number; cliente: string; gestor_id: number | null; gestor: string | null; limite_aprovacao: number | string | null; desconto_peca_pct: number | string; desconto_mao_obra_pct: number | string; prazo_dias: number | null; prazo_parado_horas: number | null; exige_pedido: number | boolean; ativo: number | boolean; carros: number }

function contratoDe(f: Contrato | null): Acao {
  const campos: Campo[] = [
    ...(f ? [] : [{ nome: 'cliente', rotulo: 'Cliente', tipo: 'busca', busca: 'cliente', obrigatorio: true } as Campo]),
    { nome: 'gestor_id', rotulo: 'Gestor que aprova', tipo: 'busca', busca: 'cliente', inicial: f?.gestor_id ? { id: f.gestor_id, nome: f.gestor ?? '' } : null, ajuda: 'Com gestor, só ele aprova.' },
    { nome: 'tem_limite', rotulo: 'Aprova sozinho até um valor', tipo: 'sim', inicial: f?.limite_aprovacao !== null && f?.limite_aprovacao !== undefined },
    { nome: 'limite_aprovacao', rotulo: 'Até quanto', tipo: 'dinheiro', inicial: numero(f?.limite_aprovacao), se: (v) => v.tem_limite === true },
    { nome: 'desconto_peca_pct', rotulo: 'Desconto em peça, %', tipo: 'decimal', meia: true, inicial: Number(f?.desconto_peca_pct ?? 0) },
    { nome: 'desconto_mao_obra_pct', rotulo: 'Desconto em mão de obra, %', tipo: 'decimal', meia: true, inicial: Number(f?.desconto_mao_obra_pct ?? 0) },
    { nome: 'prazo_dias', rotulo: 'Prazo para pagar, em dias', tipo: 'inteiro', meia: true, max: 365, inicial: f?.prazo_dias?.toString() ?? '' },
    { nome: 'prazo_parado_horas', rotulo: 'Carro parado no máximo, em horas', tipo: 'inteiro', meia: true, max: 8760, inicial: f?.prazo_parado_horas?.toString() ?? '' },
    { nome: 'exige_pedido', rotulo: 'Só fatura com o número do pedido do cliente', tipo: 'sim', inicial: f ? Boolean(Number(f.exige_pedido)) : false },
    ...(f ? [{ nome: 'ativo', rotulo: 'Contrato ativo', tipo: 'sim', inicial: Boolean(Number(f.ativo)) } as Campo] : []),
  ];
  const int = (x: unknown) => (x === '' || x === null || x === undefined ? null : Number(x));
  return { titulo: f ? `Contrato de ${f.cliente}` : 'Novo contrato de frota', confirmar: 'Salvar contrato', campos, metodo: 'PUT', url: f ? `frotas/${f.contact_id}` : '',
    corpo: (v) => ({ gestor_id: (v.gestor_id as Opcao | null)?.id ?? null, limite_aprovacao: v.tem_limite === true ? Number(v.limite_aprovacao) || 0 : null, desconto_peca_pct: Number(v.desconto_peca_pct) || 0, desconto_mao_obra_pct: Number(v.desconto_mao_obra_pct) || 0,
      prazo_dias: int(v.prazo_dias), prazo_parado_horas: int(v.prazo_parado_horas), exige_pedido: v.exige_pedido === true, ...(f ? { ativo: v.ativo === true } : {}) }) };
}

function CustoPorCarro({ c, f, de, ate }: { c: Contexto; f: Contrato; de: string; ate: string }) {
  return (
    <Lista<{ vehicle_id: number; placa: string | null; os: number; gasto: number; km: number | null; por_km: number | null }> titulo={`Gasto por carro, ${f.cliente}`} nota={`De ${dia(de)} a ${dia(ate)}.`} url={`frotas/${f.contact_id}/custos?de=${de}&ate=${ate}&v=${c.vez}`} chaveDados="carros" chave={(l) => l.vehicle_id} vazio="Nenhuma OS concluída no período."
      colunas={[{ titulo: 'Placa', valor: (l) => l.placa }, { titulo: 'OS', numero: true, valor: (l) => l.os }, { titulo: 'Gasto', numero: true, valor: (l) => reais(l.gasto) }, { titulo: 'Rodou', numero: true, valor: (l) => (l.km === null ? '' : `${l.km.toLocaleString('pt-BR')} km`) }, { titulo: 'Por km', numero: true, valor: (l) => (l.por_km === null ? '' : reais(l.por_km)) }]} />
  );
}

const DA_FROTA: Campo = { nome: 'cliente', rotulo: 'Cliente', tipo: 'busca', busca: 'cliente', obrigatorio: true };
const KM_DA_FROTA: Acao = { titulo: 'Trazer km da frota', descricao: 'Cole da planilha do cliente. A manutenção vencida é refeita com esses números.', confirmar: 'Trazer', url: '', urlDe: (v) => `frotas/${(v.cliente as Opcao).id}/leituras`,
  campos: [DA_FROTA, { nome: 'planilha', rotulo: 'Placa, data, km e horas', tipo: 'area', obrigatorio: true, max: 40000, ajuda: 'Uma linha por carro, com ponto e vírgula entre as colunas ou copiada direto da planilha. Exemplo: TST1A23; 24/12/2026; 84.200; 1.250. As horas são opcionais.' }],
  corpo: (v) => ({ planilha: v.planilha }) };
const ENDERECO_DO_RASTREADOR: Acao = { titulo: 'Ligar rastreador', descricao: 'Cria um endereço para o sistema da frota mandar km e horas sozinho. Passe só para quem cuida desse sistema.', confirmar: 'Copiar endereço', url: '', urlDe: (v) => `frotas/${(v.cliente as Opcao).id}/link-de-leituras`,
  campos: [DA_FROTA], corpo: () => ({}), aoTerminar: (r) => { void navigator.clipboard?.writeText(String(r.url)).catch(() => toast.error('Não foi possível copiar o endereço.')); } };

export function Frota({ c }: { c: Contexto }) {
  const [aberto, setAberto] = useState<Contrato | null>(null);
  const frotas = useLeitura<{ frotas: Contrato[] }>(c.veValores ? `frotas?v=${c.vez}` : null);
  const copiar = async (f: Contrato) => {
    try { await navigator.clipboard.writeText((await pedir<{ url: string }>(`frotas/${f.contact_id}/link`)).url); toast.success('Link copiado. Vale por 60 dias e mostra só os carros e as OS deste cliente.'); }
    catch (e) { toast.error(e instanceof Error ? e.message : 'Não foi possível copiar o link.'); }
  };
  const novo = contratoDe(null);
  const plano: Acao = { titulo: 'Novo plano de manutenção', descricao: 'Vence o que chegar primeiro.', confirmar: 'Salvar plano', url: '', campos: [
    { nome: 'veiculo', rotulo: 'Veículo', tipo: 'busca', busca: 'veiculo', obrigatorio: true }, { nome: 'descricao', rotulo: 'O que fazer', tipo: 'texto', obrigatorio: true, max: 150 },
    { nome: 'a_cada_km', rotulo: 'A cada quantos km', tipo: 'inteiro', meia: true }, { nome: 'ultimo_km', rotulo: 'Km da última vez', tipo: 'inteiro', meia: true },
    { nome: 'a_cada_dias', rotulo: 'A cada quantos dias', tipo: 'inteiro', meia: true, max: 3650 }, { nome: 'ultima_data', rotulo: 'Data da última vez', tipo: 'data', meia: true },
    { nome: 'a_cada_horas', rotulo: 'A cada quantas horas', tipo: 'inteiro', meia: true }, { nome: 'ultimas_horas', rotulo: 'Horas da última vez', tipo: 'inteiro', meia: true }] };
  const de = `${c.hoje.slice(0, 4)}-01-01`;
  return (
    <>
      {c.veValores ? (
        <Parte titulo="Contratos" acao={c.gerente ? <Button type="button" size="sm" variant="outline" onClick={() => c.abrir({ ...novo, urlDe: (v) => `frotas/${(v.cliente as Opcao).id}` })}>Novo contrato</Button> : undefined}>
          {frotas.dados === null || frotas.erro ? <ParteCarregando erro={frotas.erro} reler={frotas.reler} /> : (
            <Tabela rotulo="Contratos" linhas={frotas.dados.frotas} chave={(l) => l.contact_id} vazio="Nenhum contrato de frota."
              colunas={[{ titulo: 'Cliente', valor: (l) => <><span className="font-medium">{l.cliente}</span>{Number(l.ativo) ? null : <span className="text-muted-foreground"> (parado)</span>}</> }, { titulo: 'Carros', numero: true, valor: (l) => l.carros },
                { titulo: 'Aprova sozinho até', numero: true, valor: (l) => (l.limite_aprovacao === null ? 'Sempre pede aprovação' : reais(l.limite_aprovacao)) }, { titulo: 'Gestor', valor: (l) => l.gestor ?? <span className="text-muted-foreground">Sem gestor</span> }, { titulo: 'Prazo', numero: true, valor: (l) => (l.prazo_dias ? `${l.prazo_dias} dias` : 'À vista') }]}
              acoes={(l) => (
                <>
                  <Button size="sm" variant="ghost" aria-pressed={aberto?.contact_id === l.contact_id} onClick={() => setAberto(aberto?.contact_id === l.contact_id ? null : l)}>Gastos</Button>
                  <Button size="sm" variant="ghost" onClick={() => void copiar(l)}>Copiar link</Button>
                  {c.on('ia') ? <RelatorioDaFrota contato={l.contact_id} cliente={l.cliente} hoje={c.hoje} /> : null}
                  <Button size="sm" variant="ghost" onClick={() => c.abrir({ titulo: `Fatura do mês de ${l.cliente}`, descricao: 'Junta numa conta só as OS concluídas e ainda em aberto. As contestadas ficam de fora.', confirmar: 'Criar fatura', url: `frotas/${l.contact_id}/fatura`,
                    campos: [{ nome: 'mes', rotulo: 'Mês', tipo: 'lista', obrigatorio: true, meia: true, inicial: c.hoje.slice(0, 7), opcoes: mesesAte(c.hoje) }, { nome: 'vencimento', rotulo: 'Vencimento', tipo: 'data', obrigatorio: true, meia: true }] })}>Faturar</Button>
                  {c.gerente ? <Button size="sm" variant="ghost" onClick={() => c.abrir(contratoDe(l))}>Mudar</Button> : null}
                </>
              )} />
          )}
        </Parte>
      ) : null}
      {aberto ? <CustoPorCarro c={c} f={aberto} de={de} ate={c.hoje} /> : null}
      <Planos c={c} />
      <Inline wrap gap={2} className="-mt-5 mb-9">
        <Button type="button" size="sm" variant="outline" onClick={() => c.abrir({ ...plano, urlDe: (v) => `veiculos/${(v.veiculo as Opcao).id}/planos` })}>Novo plano de manutenção</Button>
        <Button type="button" size="sm" variant="outline" onClick={() => c.abrir(KM_DA_FROTA)}>Trazer km da frota</Button>
        {c.gerente ? <Button type="button" size="sm" variant="ghost" onClick={() => c.abrir(ENDERECO_DO_RASTREADOR)}>Ligar rastreador</Button> : null}
      </Inline>
    </>
  );
}

// ---- Números ---------------------------------------------------------------------------------------------

function Numero({ rotulo, valor, nota }: { rotulo: string; valor: ReactNode; nota?: string }) {
  return <div><dt className="text-xs text-muted-foreground">{rotulo}</dt><dd className="mt-0.5 text-xl font-semibold tabular-nums tracking-tight text-foreground">{valor}</dd>{nota ? <dd className="text-xs text-muted-foreground">{nota}</dd> : null}</div>;
}

interface Produtividade { user_id: number; nome: string; horas: number; horas_escala: number; ocupacao: number | null; eficiencia: number | null }
interface Comissao { user_id: number; nome: string; base: number; valor: number; estornado: number }

export function Numeros({ c }: { c: Contexto }) {
  const [de, setDe] = useState(`${c.hoje.slice(0, 8)}01`);
  const [ate, setAte] = useState(c.hoje);
  const valido = de !== '' && ate !== '' && de <= ate;
  const q = `de=${de}&ate=${ate}`;
  const ind = useLeitura<{ decididas: number; aprovadas: number; taxa: number | null; os_cobradas: number; valor_medio: number | null }>(valido && c.on('orcamento') && c.veValores ? `indicadores?${q}` : null);
  const prod = useLeitura<{ mecanicos: Produtividade[]; comissoes: Comissao[] }>(valido && c.on('equipe') && c.veValores ? `produtividade?${q}` : null);
  return (
    <>
      <Inline gap={3} align="end" wrap className="mb-6">
        <Stack gap={1}><Label htmlFor="gestao-de">De</Label><Input id="gestao-de" type="date" value={de} max={ate} onChange={(e) => setDe(e.target.value)} className="w-40" /></Stack>
        <Stack gap={1}><Label htmlFor="gestao-ate">Até</Label><Input id="gestao-ate" type="date" value={ate} min={de} onChange={(e) => setAte(e.target.value)} className="w-40" /></Stack>
      </Inline>
      {!valido ? <p role="alert" className="text-sm text-muted-foreground">Escolha um período válido.</p> : (
        <>
          {c.on('orcamento') && c.veValores ? (
            <Parte titulo="Orçamentos">
              {ind.dados === null || ind.erro ? <ParteCarregando erro={ind.erro} reler={ind.reler} /> : (
                <Grid asChild fit="sm" gap={6} className="rounded-lg border border-border bg-card p-4"><dl>
                  <Numero rotulo="Aprovados" valor={ind.dados.taxa === null ? 'Nenhum ainda' : pct(ind.dados.taxa)} nota={`${ind.dados.aprovadas} de ${ind.dados.decididas} ${ind.dados.decididas === 1 ? 'respondido' : 'respondidos'}`} />
                  <Numero rotulo="Valor médio por OS" valor={ind.dados.valor_medio === null ? 'Sem OS cobrada' : reais(ind.dados.valor_medio)} nota={ind.dados.os_cobradas === 1 ? '1 OS cobrada' : `${ind.dados.os_cobradas} OS cobradas`} />
                </dl></Grid>
              )}
            </Parte>
          ) : null}
          {c.on('equipe') && c.veValores ? (
            <>
              <Parte titulo="Produtividade" nota="Eficiência é o tempo previsto dividido pelo feito: acima de 100% foi mais rápido que o previsto.">
                {prod.dados === null || prod.erro ? <ParteCarregando erro={prod.erro} reler={prod.reler} /> : (
                  <Tabela rotulo="Produtividade" linhas={prod.dados.mecanicos} chave={(l) => l.user_id} vazio="Nenhum tempo marcado no período."
                    colunas={[{ titulo: 'Mecânico', valor: (l) => l.nome }, { titulo: 'Horas', numero: true, valor: (l) => l.horas.toLocaleString('pt-BR') }, { titulo: 'Horas de turno', numero: true, valor: (l) => l.horas_escala.toLocaleString('pt-BR') }, { titulo: 'Ocupação', numero: true, valor: (l) => pct(l.ocupacao) }, { titulo: 'Eficiência', numero: true, valor: (l) => pct(l.eficiencia) }]} />
                )}
              </Parte>
              <Parte titulo="Comissão" nota="Conta para conferência: o pagamento continua sendo feito por vocês.">
                {prod.dados === null || prod.erro ? <ParteCarregando erro={prod.erro} reler={prod.reler} /> : (
                  <Tabela rotulo="Comissão" linhas={prod.dados.comissoes} chave={(l) => l.user_id} vazio="Nenhuma comissão no período."
                    colunas={[{ titulo: 'Mecânico', valor: (l) => l.nome }, { titulo: 'Mão de obra', numero: true, valor: (l) => reais(l.base) }, { titulo: 'Comissão', numero: true, valor: (l) => <b className="font-semibold">{reais(l.valor)}</b> }, { titulo: 'Estornado', numero: true, valor: (l) => (l.estornado > 0 ? reais(l.estornado) : '') }]} />
                )}
              </Parte>
            </>
          ) : null}
          {c.on('garantia') ? (
            <Lista<{ user_id: number; nome: string; concluidos: number; voltaram: number; indice: number }> titulo="Serviços que voltaram" url={`retornos?${q}`} chaveDados="retornos" chave={(l) => l.user_id} vazio="Nenhum serviço concluído com mecânico no período."
              colunas={[{ titulo: 'Mecânico', valor: (l) => l.nome }, { titulo: 'Concluídos', numero: true, valor: (l) => l.concluidos }, { titulo: 'Voltaram', numero: true, valor: (l) => l.voltaram }, { titulo: 'Índice', numero: true, valor: (l) => pct(l.indice) }]} />
          ) : null}
          {c.on('unidades') && c.veValores && c.veUnidades ? (
            <Lista<{ unidade: string; os: number; faturado: number; valor_medio: number | null; dias_medio: number | null }> titulo="Unidades" url={`unidades?${q}`} chaveDados="unidades" chave={(l) => l.unidade} vazio="Nenhuma unidade."
              colunas={[{ titulo: 'Unidade', valor: (l) => l.unidade }, { titulo: 'OS', numero: true, valor: (l) => l.os }, { titulo: 'Faturado', numero: true, valor: (l) => reais(l.faturado) }, { titulo: 'Valor médio', numero: true, valor: (l) => (l.valor_medio === null ? '' : reais(l.valor_medio)) }, { titulo: 'Dias na oficina', numero: true, valor: (l) => l.dias_medio?.toLocaleString('pt-BR') ?? '' }]} />
          ) : null}
        </>
      )}
    </>
  );
}

// ---- Ajustes ---------------------------------------------------------------------------------------------

interface Ajustes {
  desconto_max_pct: number; consumo_pct: number; consumo_teto: number; comissao_pct: number; taxa_cartao_pct: number; custo_hora: number; garantia_dias: number; dias_parado: number;
  tolerancia_tempo_pct: number; exige_pagamento: boolean; exige_qualidade: boolean; pesquisa: boolean; boxes: string[]; margens: Array<{ ate: number | null; pct: number }>;
}
const campoPct = (nome: string, rotulo: string, a: Ajustes, ajuda?: string): Campo => ({ nome, rotulo, tipo: 'decimal', meia: true, inicial: Number(a[nome as keyof Ajustes]) || 0, ajuda });
const simOuNao = (v: boolean) => (v ? 'Sim' : 'Não');

export function AjustesDaOficina({ c }: { c: Contexto }) {
  const { dados, erro, reler } = useLeitura<{ recursos: Record<string, string>; ligados: Recurso[]; ajustes: Ajustes }>(`recursos?v=${c.vez}`);
  if (dados === null || erro) return <ParteCarregando erro={erro} reler={reler} />;
  const a = dados.ajustes;
  const salvar = { confirmar: 'Salvar', url: 'recursos/ajustes', metodo: 'PUT' as const };
  const faixas = a.margens;
  const [f1, f2, f3] = [faixas[0] ?? { ate: 50, pct: 100 }, faixas[1] ?? { ate: 300, pct: 60 }, faixas[faixas.length - 1] ?? { ate: null, pct: 40 }];
  const grupos: Array<{ titulo: string; quando: boolean; fatos: Array<[string, string]>; acao: Acao }> = [
    { titulo: 'Orçamento', quando: c.on('orcamento'), fatos: [['Desconto sem gerente', `até ${pct(a.desconto_max_pct)}`], ['Material de consumo', a.consumo_pct > 0 ? `${pct(a.consumo_pct)}${a.consumo_teto > 0 ? `, no máximo ${reais(a.consumo_teto)}` : ''}` : 'Não cobra']],
      acao: { ...salvar, titulo: 'Orçamento', campos: [campoPct('desconto_max_pct', 'Desconto sem o gerente, %', a), campoPct('consumo_pct', 'Material de consumo, %', a, 'Sobre a mão de obra e as peças.'), { nome: 'consumo_teto', rotulo: 'Máximo do material de consumo', tipo: 'dinheiro', inicial: a.consumo_teto, ajuda: 'Zero: sem máximo.' }] } },
    { titulo: 'Peças', quando: c.on('pecas'), fatos: [['Margem por custo', faixas.map((f) => `${f.ate === null ? 'acima disso' : `até ${reais(f.ate)}`}: ${pct(f.pct)}`).join(' · ')], ['Taxa do cartão', pct(a.taxa_cartao_pct)], ['Custo da hora', reais(a.custo_hora)]],
      acao: { ...salvar, titulo: 'Peças e lucro', campos: [
        { nome: 'ate1', rotulo: 'Peça barata: custo até', tipo: 'dinheiro', meia: true, inicial: Number(f1.ate) || 0 }, { nome: 'pct1', rotulo: 'Margem, %', tipo: 'decimal', meia: true, inicial: f1.pct },
        { nome: 'ate2', rotulo: 'Peça média: custo até', tipo: 'dinheiro', meia: true, inicial: Number(f2.ate) || 0 }, { nome: 'pct2', rotulo: 'Margem, %', tipo: 'decimal', meia: true, inicial: f2.pct },
        { nome: 'pct3', rotulo: 'Acima disso, margem, %', tipo: 'decimal', inicial: f3.pct }, campoPct('taxa_cartao_pct', 'Taxa do cartão, %', a), { nome: 'custo_hora', rotulo: 'Custo da hora da equipe', tipo: 'dinheiro', meia: true, inicial: a.custo_hora }],
        corpo: (v) => ({ margens: [{ ate: v.ate1, pct: v.pct1 }, { ate: v.ate2, pct: v.pct2 }, { ate: null, pct: v.pct3 }], taxa_cartao_pct: v.taxa_cartao_pct, custo_hora: v.custo_hora }) } },
    { titulo: 'Entrega', quando: c.on('entrega'), fatos: [['Só entrega depois de receber', simOuNao(a.exige_pagamento)], ['Só entrega com qualidade conferida', simOuNao(a.exige_qualidade)], ['Avisa carro parado depois de', `${a.dias_parado} dias`], ['Pesquisa de satisfação', simOuNao(a.pesquisa)]],
      acao: { ...salvar, titulo: 'Entrega', campos: [{ nome: 'exige_pagamento', rotulo: 'Só entregar depois de receber', tipo: 'sim', inicial: a.exige_pagamento, ajuda: 'O gerente pode liberar, com motivo.' }, { nome: 'exige_qualidade', rotulo: 'Só entregar com a qualidade conferida', tipo: 'sim', inicial: a.exige_qualidade },
        { nome: 'dias_parado', rotulo: 'Avisar carro parado depois de quantos dias', tipo: 'inteiro', max: 365, obrigatorio: true, inicial: String(a.dias_parado) }, { nome: 'pesquisa', rotulo: 'Mandar pesquisa de satisfação dois dias depois da entrega', tipo: 'sim', inicial: a.pesquisa, ajuda: 'O cliente recebe uma mensagem no WhatsApp.' }] } },
    { titulo: 'Garantia', quando: c.on('garantia'), fatos: [['Prazo padrão', `${a.garantia_dias} dias`]], acao: { ...salvar, titulo: 'Garantia', campos: [{ nome: 'garantia_dias', rotulo: 'Prazo padrão, em dias', tipo: 'inteiro', max: 3650, obrigatorio: true, inicial: String(a.garantia_dias), ajuda: 'Vale para o item que não tem prazo próprio.' }] } },
    { titulo: 'Equipe', quando: c.on('equipe'), fatos: [['Boxes', a.boxes.length > 0 ? a.boxes.join(', ') : 'Nenhum cadastrado'], ['Comissão padrão', a.comissao_pct > 0 ? pct(a.comissao_pct) : 'Sem comissão'], ['Tolerância no tempo', pct(a.tolerancia_tempo_pct)]],
      acao: { ...salvar, titulo: 'Equipe', campos: [{ nome: 'boxes', rotulo: 'Boxes, um por linha', tipo: 'area', max: 3000, inicial: a.boxes.join('\n') }, campoPct('comissao_pct', 'Comissão padrão, %', a, 'Sobre a mão de obra. Vale para quem não tem a sua no cadastro.'), campoPct('tolerancia_tempo_pct', 'Tolerância no tempo, %', a)],
        corpo: (v) => ({ boxes: [...new Set(String(v.boxes ?? '').split('\n').map((b) => b.trim()).filter(Boolean))], comissao_pct: v.comissao_pct, tolerancia_tempo_pct: v.tolerancia_tempo_pct }) } },
  ];
  return (
    <>
      {grupos.filter((g) => g.quando).map((g) => (
        <Parte key={g.titulo} titulo={g.titulo} acao={<Button type="button" size="sm" variant="outline" onClick={() => c.abrir(g.acao)}>Mudar</Button>}>
          <Grid asChild fit="sm" gap={4} className="rounded-lg border border-border bg-card p-4 text-sm"><dl>
            {g.fatos.map(([r, v]) => <div key={r}><dt className="text-xs text-muted-foreground">{r}</dt><dd className="mt-0.5 text-foreground">{v}</dd></div>)}
          </dl></Grid>
        </Parte>
      ))}
      <Parte titulo="Funções ligadas" nota="Ligar ou desligar é com o suporte do oimpresso.">
        <ul className="rounded-lg border border-border bg-card px-4 py-1 text-sm">
          {dados.ligados.map((r) => <li key={r} className="border-b border-border/60 py-2 text-foreground last:border-b-0">{dados.recursos[r]}</li>)}
        </ul>
      </Parte>
    </>
  );
}
