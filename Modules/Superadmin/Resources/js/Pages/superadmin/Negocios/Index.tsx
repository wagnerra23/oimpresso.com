// @memcofre
//   tela: /superadmin/business
//   module: Superadmin
//   stories: SA-O2 (Blade/AdminLTE + DataTables → Inertia) · lista única de Clientes ([W] 2026-12-22)
//   permissao: superadmin
//
// Lista única de CLIENTES da plataforma, Office e online. Responde: "quem é este cliente, de qual
// sistema, ele usa, e o que tem contratado?".
// Charter: ./Index.charter.md · Casos: ./Index.casos.md
// Âncora de design: prototipo-ui/cowork/Wagner/clientes-plataforma.html (aprovada por [W] 2026-12-22)
// RUNBOOK: memory/requisitos/Superadmin/RUNBOOK-negocios.md
//
// Paginação é SERVER-SIDE (o backend devolve uma página por vez). O protótipo pagina no
// cliente porque trabalha com mock de 12 linhas; em produção são centenas de negócios, e
// trazer tudo pro browser seria a mesma dívida que o DataTables tinha.
//
// O drawer de detalhe (PT-02) entrou na SA-O2b: é um ESTADO da lista (`?negocio=<id>` via
// partial reload), não outra tela. Duas seções do F1 ficaram DE FORA por falta de vínculo no
// dado, não por esquecimento — o `detalheDoNegocio()` do controller explica cada uma.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Card, CardContent } from '@/Components/ui/card';
import { Badge } from '@/Components/ui/badge';
import { Input } from '@/Components/ui/input';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { PageHeader } from '@/Components/PageHeader';
import SuperadminTabs from '../_components/SuperadminTabs';
import EmptyState from '@/Components/shared/EmptyState';
import { cn } from '@/Lib/utils';
import { Select, plural, tomDaAssinatura } from '../_components/assinatura';
import {
  AvisoConferir,
  SecaoOffice,
  SeloDoSistema,
  SituacaoDaAssinatura,
  SituacaoDaLicenca,
  SituacaoDeUso,
} from './_components/SistemaDoCliente';
import {
  linhasDeUso,
  maquinasEVersao,
  textoDePessoas,
  type Maquinas,
  type Pessoas,
  type Sinal,
  type Sistema,
} from './_components/sistema';
import {
  Linha,
  Secao,
  SecaoCadastro,
  SecaoLocais,
  SecaoUsuarios,
  type Cadastro,
  type Local,
  type Usuarios,
} from './_components/SecoesDoDetalhe';
import { SecaoRegras, type RegraDaPlataforma } from './_components/RegrasDaPlataforma';
import { Casca } from './_components/Gaveta';
import { NovoNegocio, NovoNegocioEsqueleto, type FormNovo } from './_components/NovoNegocio';
import { AdicionarAssinatura, type OpcoesAssinatura } from './_components/AdicionarAssinatura';

interface Filtros {
  q: string;
  sistema: Sistema | null;
  uso: string | null;
  contrato: string | null;
  pacote: string | null;
  ordem: string;
}

type Contagens = Record<'todos' | Sistema, { total: number; em_uso: number }>;

interface PacoteOpcao {
  id: number;
  nome: string;
}

interface NegocioLinha {
  id: number;
  nome: string;
  dono: string | null;
  email: string | null;
  cidade: string | null;
  pacote: string | null;
  ativo: boolean;
  assinatura: string;
  sistema: Sistema;
  bloqueado: boolean;
  demonstracao?: boolean;
  uso: Sinal;
  maquinas: Maquinas;
}

interface Pagina {
  linhas: NegocioLinha[];
  total: number;
  pagina: number;
  paginas: number;
  por_pagina: number;
}

interface HistoricoItem {
  id: number;
  pacote: string | null;
  inicio: string | null;
  fim: string | null;
  fim_teste: string | null;
  pago_via: string | null;
  transacao: string | null;
  lancada_em: string | null;
  lancada_por: string | null;
  situacao: string;
}

interface UsoItem {
  rotulo: string;
  usado: number;
  /** null = sem pacote vigente · 0 = ILIMITADO (convenção do UltimatePOS, confirmada por [W]) */
  teto: number | null;
}

interface Detalhe {
  id: number;
  nome: string;
  cidade: string | null;
  ativo: boolean;
  criado: string | null;
  dono: string | null;
  email: string | null;
  fone_dono: string | null;
  fone_negocio: string | null;
  ultima_venda: string | null;
  uso: UsoItem[];
  historico: HistoricoItem[];
  cadastro: Cadastro;
  locais: Local[];
  usuarios: Usuarios;
  regras?: RegraDaPlataforma[];
  opcoes_assinatura: OpcoesAssinatura;
  sistema: Sistema;
  bloqueado: boolean;
  sinal: Sinal;
  maquinas: Maquinas;
  pessoas: Pessoas | null;
  suporte: boolean;
}

interface Props {
  filtros: Filtros;
  aberto?: number | null;
  pacotes?: PacoteOpcao[];
  contagens?: Contagens;
  negocios?: Pagina;
  detalhe?: Detalhe | null;
  novo?: boolean;
  formNovo?: FormNovo | null;
}

const ROTA = '/superadmin/business';

const ABAS: { v: Sistema | null; label: string }[] = [
  { v: null, label: 'Todos' },
  { v: 'office', label: 'Office' },
  { v: 'online', label: 'Online' },
];

const USOS = [
  { v: '', label: 'Uso: todos' },
  { v: 'em', label: 'Em uso' },
  { v: 'sem', label: 'Sem uso recente' },
  { v: 'conferir', label: 'Para conferir' },
];

/** O contrato é o do sistema do cliente: a aba escolhida só oferece o que existe nela. */
const CONTRATOS: { v: string; label: string; de?: Sistema }[] = [
  { v: '', label: 'Contrato: todos' },
  { v: 'liberado', label: 'Licença liberada', de: 'office' },
  { v: 'bloqueado', label: 'Licença bloqueada', de: 'office' },
  { v: 'ativa', label: 'Assinatura vigente', de: 'online' },
  { v: 'pendente', label: 'Assinatura pendente', de: 'online' },
  { v: 'vencida', label: 'Assinatura vencida', de: 'online' },
  { v: 'bloqueada', label: 'Assinatura bloqueada', de: 'online' },
  { v: 'cancelada', label: 'Assinatura cancelada', de: 'online' },
  { v: 'sem', label: 'Sem assinatura', de: 'online' },
  { v: 'inativo', label: 'Cadastro desativado' },
];

function NegociosIndex({ filtros, aberto, pacotes, contagens, negocios, detalhe, novo, formNovo }: Props) {
  const [q, setQ] = useState(filtros.q ?? '');
  const buscaRef = useRef<HTMLInputElement>(null);
  const primeiraRodada = useRef(true);
  // Os atalhos de teclado chamam a versão MAIS RECENTE de abrir/fechar "Novo negócio" (que lê
  // os filtros do render atual) sem re-registrar o listener a cada render.
  const acoesNovo = useRef<{ abrir: () => void; fechar: () => void }>({ abrir: () => {}, fechar: () => {} });

  // `/` foca a busca — atalho que o F1 pede (UC-SA-004).
  useEffect(() => {
    const h = (e: KeyboardEvent) => {
      const alvo = (e.target as HTMLElement)?.tagName;
      if (alvo === 'INPUT' || alvo === 'TEXTAREA' || alvo === 'SELECT' || e.metaKey || e.ctrlKey) return;
      if (e.key === '/') {
        e.preventDefault();
        buscaRef.current?.focus();
      }
      // `n` abre "Novo negócio" — o atalho do protótipo (ViewNegocios).
      if (e.key === 'n') {
        e.preventDefault();
        acoesNovo.current.abrir();
      }
    };
    document.addEventListener('keydown', h);
    return () => document.removeEventListener('keydown', h);
  }, []);

  // Busca com debounce 300ms — mesmo padrão do Usuario360 do módulo.
  useEffect(() => {
    if (primeiraRodada.current) {
      primeiraRodada.current = false;
      return;
    }
    const t = setTimeout(() => {
      if (q.trim() === (filtros.q ?? '').trim()) return;
      irPara({ q: q.trim(), page: undefined });
    }, 300);
    return () => clearTimeout(t);
  }, [q, filtros.q]);

  // O drawer é um ESTADO da lista: `?negocio=<id>` no partial reload, sem rota nova.
  const abrir = (id: number) => {
    router.get(
      ROTA,
      { ...filtrosAtuais(), negocio: id },
      { only: ['detalhe', 'aberto'], preserveState: true, preserveScroll: true, replace: true },
    );
  };

  const fechar = () => {
    router.get(
      ROTA,
      filtrosAtuais(),
      { only: ['detalhe', 'aberto'], preserveState: true, preserveScroll: true, replace: true },
    );
  };

  // "Novo negócio" também é estado da lista (`?novo=1`): as opções do form só vêm quando abre.
  const abrirNovo = () => {
    router.get(
      ROTA,
      { ...filtrosAtuais(), novo: 1 },
      { only: ['novo', 'formNovo'], preserveState: true, preserveScroll: true, replace: true },
    );
  };

  const fecharNovo = () => {
    router.get(
      ROTA,
      filtrosAtuais(),
      { only: ['novo', 'formNovo'], preserveState: true, preserveScroll: true, replace: true },
    );
  };

  acoesNovo.current = { abrir: abrirNovo, fechar: fecharNovo };

  useEffect(() => {
    if (!novo) return;
    const h = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && !e.defaultPrevented) acoesNovo.current.fechar();
    };
    document.addEventListener('keydown', h);
    return () => document.removeEventListener('keydown', h);
  }, [novo]);

  // `esc` fecha — o F1 pede (UC-SA-005). Só escuta quando há drawer aberto.
  useEffect(() => {
    if (!aberto) return;
    const h = (e: KeyboardEvent) => {
      // O diálogo "Definir senha" fecha primeiro: o Radix marca o esc como tratado.
      if (e.key === 'Escape' && !e.defaultPrevented) fechar();
    };
    document.addEventListener('keydown', h);
    return () => document.removeEventListener('keydown', h);
  }, [aberto]);

  const filtrosAtuais = (): Record<string, string | number | undefined> => ({
    q: filtros.q || undefined,
    sistema: filtros.sistema || undefined,
    uso: filtros.uso || undefined,
    contrato: filtros.contrato || undefined,
    pacote: filtros.pacote || undefined,
    ordem: filtros.ordem === 'uso' ? undefined : filtros.ordem,
  });

  /** Toda navegação preserva os demais filtros — trocar um não zera os outros. */
  const irPara = (mudanca: Record<string, string | number | undefined>) => {
    router.get(
      ROTA,
      { ...filtrosAtuais(), ...mudanca },
      { only: ['negocios', 'filtros'], preserveState: true, preserveScroll: true, replace: true },
    );
  };

  /** A aba leva junto os filtros, menos o que não existe no sistema escolhido. */
  const trocarAba = (sistema: Sistema | null) => {
    const contrato = CONTRATOS.find((c) => c.v === filtros.contrato);
    const some = sistema !== null && contrato?.de !== undefined && contrato.de !== sistema;
    irPara({
      sistema: sistema ?? undefined,
      page: undefined,
      ...(some ? { contrato: undefined } : {}),
      // O filtro de pacote só aparece no online: fora dele ficaria ligado sem ninguém ver.
      ...(sistema === 'online' ? {} : { pacote: undefined }),
    });
  };

  const temFiltro = (filtros.q ?? '') !== '' || !!filtros.uso || !!filtros.contrato || !!filtros.pacote;
  const limpar = () => {
    setQ('');
    irPara({ q: undefined, uso: undefined, contrato: undefined, pacote: undefined, page: undefined });
  };
  const daAba = contagens?.[filtros.sistema ?? 'todos'];
  const ondeDaAba = filtros.sistema === 'office' ? 'no Office' : filtros.sistema === 'online' ? 'no online' : 'cadastrados';

  return (
    <div className="pb-8">
      <PageHeader below={<SuperadminTabs />}
        title="Clientes"
        subtitle={daAba ? `${daAba.em_uso} em uso de ${daAba.total} ${ondeDaAba}` : 'Quem usa o Office e quem usa o online'}
        actions={
          <Button size="sm" className="h-8 text-xs" onClick={abrirNovo} data-contract="superadmin.negocios.novo-botao">
            Novo cliente <kbd className="ml-1 rounded border px-1 text-[10px] opacity-70">n</kbd>
          </Button>
        }
      />

      <nav aria-label="Sistema do cliente" className="flex gap-1 border-b px-6 pt-2" data-contract="superadmin.negocios.sistemas">
        {ABAS.map((aba) => (
          <button
            key={aba.label}
            type="button"
            aria-current={filtros.sistema === aba.v ? 'true' : undefined}
            onClick={() => trocarAba(aba.v)}
            className={cn(
              'min-h-11 border-b-2 px-3 text-base',
              filtros.sistema === aba.v ? 'border-primary font-semibold text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground',
            )}
          >
            {aba.label}
            {contagens && <span className="ml-1.5 font-normal tabular-nums text-muted-foreground">{contagens[aba.v ?? 'todos'].total}</span>}
          </button>
        ))}
      </nav>

      <div className="flex flex-wrap items-center gap-2 px-6 pt-4" data-contract="superadmin.negocios.busca-filtros">
        <Input
          ref={buscaRef}
          value={q}
          onChange={(e) => setQ(e.target.value)}
          placeholder="Buscar por empresa, dono, cidade ou número"
          aria-label="Buscar cliente"
          className="h-9 w-full max-w-sm text-sm"
        />

        <Select rotulo="Uso" valor={filtros.uso ?? ''} opcoes={USOS} onChange={(v) => irPara({ uso: v || undefined, page: undefined })} />
        <Select
          rotulo="Contrato"
          valor={filtros.contrato ?? ''}
          opcoes={CONTRATOS.filter((c) => !c.de || !filtros.sistema || c.de === filtros.sistema)}
          onChange={(v) => irPara({ contrato: v || undefined, page: undefined })}
        />
        {/* Pacote é do online; no Office o filtro só confundiria. */}
        {filtros.sistema === 'online' && (
          <Deferred data="pacotes" fallback={<Skeleton className="h-9 w-40" />}>
            <FiltroPacote pacotes={pacotes} valor={filtros.pacote ?? ''} onChange={(v) => irPara({ pacote: v || undefined, page: undefined })} />
          </Deferred>
        )}

        {temFiltro && (
          <Button
            variant="ghost"
            size="sm"
            className="h-9 text-xs"
            onClick={limpar}
          >
            Limpar
          </Button>
        )}
      </div>

      <div className="px-6 pt-4">
        <Deferred data="negocios" fallback={<Card><CardContent className="p-4"><Skeleton className="h-64 w-full" /></CardContent></Card>}>
          <Tabela negocios={negocios} busca={filtros.q ?? ''} temFiltro={temFiltro} ordem={filtros.ordem} irPara={irPara} onAbrir={abrir} />
        </Deferred>
      </div>

      {aberto ? (
        <Deferred data="detalhe" fallback={<DrawerEsqueleto onFechar={fechar} />}>
          <Drawer detalhe={detalhe} onFechar={fechar} />
        </Deferred>
      ) : null}

      {novo ? (
        <Deferred data="formNovo" fallback={<NovoNegocioEsqueleto onFechar={fecharNovo} />}>
          {formNovo ? <NovoNegocio opcoes={formNovo} onFechar={fecharNovo} /> : <NovoNegocioEsqueleto onFechar={fecharNovo} />}
        </Deferred>
      ) : null}
    </div>
  );
}

/* O <Deferred> segura o filho até a prop chegar; ele NÃO injeta — cada bloco recebe o valor. */

function FiltroPacote({
  pacotes,
  valor,
  onChange,
}: {
  pacotes?: PacoteOpcao[];
  valor: string;
  onChange: (v: string) => void;
}) {
  const opcoes = [{ v: '', label: 'Pacote: todos' }, ...(pacotes ?? []).map((p) => ({ v: String(p.id), label: p.nome }))];

  return <Select rotulo="Pacote" valor={valor} opcoes={opcoes} onChange={onChange} />;
}

function Tabela({
  negocios,
  busca,
  temFiltro,
  ordem,
  irPara,
  onAbrir,
}: {
  negocios?: Pagina;
  busca: string;
  temFiltro: boolean;
  ordem: string;
  irPara: (m: Record<string, string | number | undefined>) => void;
  onAbrir: (id: number) => void;
}) {
  const p = negocios;
  const linhas = p?.linhas ?? [];

  if (linhas.length === 0) {
    return (
      <Card>
        <CardContent className="p-0">
          <EmptyState
            title={temFiltro ? 'Nenhum cliente com esses filtros' : 'Nenhum cliente cadastrado'}
            description={
              busca
                ? `A busca por "${busca}" não retornou resultado. Tente outro termo ou limpe os filtros.`
                : temFiltro
                  ? 'Ajuste ou limpe os filtros para ver a lista completa.'
                  : 'Quando um cliente for cadastrado, ele aparece aqui.'
            }
          />
        </CardContent>
      </Card>
    );
  }

  const cabecalho = (campo: 'nome' | 'uso', rotulo: string) => {
    const ativo = ordem.replace('-', '') === campo;
    const desc = ordem.startsWith('-');
    return (
      <th className="px-4 py-2 font-medium" aria-sort={ativo ? (desc ? 'descending' : 'ascending') : 'none'}>
        <button type="button" className="min-h-8 hover:text-foreground" onClick={() => irPara({ ordem: ativo && !desc ? `-${campo}` : campo, page: undefined })}>
          {rotulo}
          {ativo ? (desc ? ' ↓' : ' ↑') : ''}
        </button>
      </th>
    );
  };

  const inicio = (p!.pagina - 1) * p!.por_pagina + 1;
  const fim = Math.min(p!.pagina * p!.por_pagina, p!.total);

  return (
    <Card>
      <CardContent className="p-0">
        <div className="overflow-x-auto">
          <table className="w-full text-base" data-contract="superadmin.negocios.tabela">
            <thead>
              <tr className="border-b text-left text-sm text-muted-foreground">
                {cabecalho('nome', 'Cliente')}
                <th className="px-4 py-2 font-medium">Sistema</th>
                {cabecalho('uso', 'Uso')}
                <th className="px-4 py-2 font-medium">Contrato</th>
                <th className="px-4 py-2 font-medium">Dono</th>
              </tr>
            </thead>
            <tbody>
              {linhas.map((n) => (
                <tr key={n.id} onClick={() => onAbrir(n.id)} className="cursor-pointer border-b align-top last:border-0 hover:bg-muted/50">
                  <td className="px-4 py-2.5">
                    {/* Botão: a linha inteira abre no mouse, e o nome abre no teclado. */}
                    <button
                      type="button"
                      className="text-left font-semibold"
                      onClick={(e) => {
                        e.stopPropagation();
                        onAbrir(n.id);
                      }}
                    >
                      {n.nome}
                    </button>
                    <span className="block text-sm text-muted-foreground">
                      nº {n.id}
                      {n.cidade ? `, ${n.cidade}` : ''}
                      {n.ativo ? '' : ' · cadastro desativado'}
                      {n.demonstracao ? ' · demonstração' : ''}
                    </span>
                  </td>
                  <td className="px-4 py-2.5">
                    <SeloDoSistema sistema={n.sistema} />
                    {n.uso.conferir && <span className="mt-0.5 block text-sm text-warning-fg">Conferir</span>}
                  </td>
                  <td className="px-4 py-2.5">
                    <SituacaoDeUso sinal={n.uso} />
                    {linhasDeUso(n.sistema, n.uso).map((l) => (
                      <span key={l} className="block text-sm text-muted-foreground">
                        {l}
                      </span>
                    ))}
                  </td>
                  <td className="px-4 py-2.5">
                    {n.sistema === 'office' ? <SituacaoDaLicenca bloqueado={n.bloqueado} /> : <SituacaoDaAssinatura rotulo={n.assinatura} />}
                    <span className="block text-sm text-muted-foreground">
                      {n.sistema === 'office' ? maquinasEVersao(n.maquinas) : n.pacote ? `Pacote ${n.pacote}` : 'Nenhum pacote'}
                    </span>
                  </td>
                  <td className="px-4 py-2.5">
                    {n.dono ?? '—'}
                    {n.email && <span className="block text-sm text-muted-foreground">{n.email}</span>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        <div className="flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3" data-contract="superadmin.negocios.paginacao">
          <span className="text-sm text-muted-foreground">
            {inicio}–{fim} de {plural(p!.total, 'cliente', 'clientes')}
          </span>
          <div className="flex gap-1.5">
            <Button variant="outline" size="sm" className="h-8 text-xs" disabled={p!.pagina <= 1} onClick={() => irPara({ page: p!.pagina - 1 })}>
              Anterior
            </Button>
            <Button variant="outline" size="sm" className="h-8 text-xs" disabled={p!.pagina >= p!.paginas} onClick={() => irPara({ page: p!.pagina + 1 })}>
              Próxima
            </Button>
          </div>
        </div>
      </CardContent>
    </Card>
  );
}

function DrawerEsqueleto({ onFechar }: { onFechar: () => void }) {
  return (
    <Casca onFechar={onFechar} titulo="Carregando cliente">
      <div className="flex flex-col gap-3 p-5">
        <Skeleton className="h-5 w-48" />
        <Skeleton className="h-3 w-32" />
        <Skeleton className="mt-4 h-40 w-full" />
        <Skeleton className="h-32 w-full" />
      </div>
    </Casca>
  );
}

function Uso({ item }: { item: UsoItem }) {
  const semPacote = item.teto === null;
  const ilimitado = item.teto === 0;
  const pct = !semPacote && !ilimitado ? Math.min((item.usado / (item.teto as number)) * 100, 100) : 0;
  // ≥90% grita, ≥70% avisa — os cortes que o F1 pede (UC-SA-006).
  const tom = pct >= 90 ? 'bg-destructive' : pct >= 70 ? 'bg-amber-500' : 'bg-primary';

  return (
    <div className="flex flex-col gap-1">
      <div className="flex items-baseline justify-between gap-3">
        <span className="text-xs text-muted-foreground">{item.rotulo}</span>
        <span className="text-xs tabular-nums">
          {item.usado}
          {semPacote ? '' : ilimitado ? ' · ilimitado' : ` / ${item.teto}`}
        </span>
      </div>
      {/* Sem teto não há barra: progresso contra ilimitado não informa nada. */}
      {!semPacote && !ilimitado && (
        <div className="h-1.5 w-full overflow-hidden rounded-full bg-muted">
          <div className={`h-full rounded-full ${tom}`} style={{ width: `${Math.max(pct, 2)}%` }} />
        </div>
      )}
    </div>
  );
}

function Drawer({ detalhe, onFechar }: { detalhe?: Detalhe | null; onFechar: () => void }) {
  // Hook antes do retorno antecipado do "não encontrado" (regra dos hooks).
  const [assinar, setAssinar] = useState(false);
  if (!detalhe) {
    return (
      <Casca onFechar={onFechar} titulo="Cliente não encontrado">
        <div className="p-5">
          <EmptyState title="Cliente não encontrado" description="Ele pode ter sido removido enquanto a lista estava aberta." />
        </div>
      </Casca>
    );
  }

  const d = detalhe;
  const vigente = d.historico.length > 0 ? d.historico[0] : null;

  return (
    <Casca onFechar={onFechar} titulo={`Cliente ${d.nome}`} largo>
      <header className="flex items-start justify-between gap-3 border-b px-5 py-4">
        <div className="min-w-0">
          <h2 className="text-lg font-semibold">{d.nome}</h2>
          <p className="mt-0.5 text-sm text-muted-foreground">
            nº {d.id} · {d.sistema === 'office' ? 'Office' : 'Online'} · {d.cidade ? `${d.cidade} · ` : ''}
            {d.criado ? `cadastro ${d.criado}` : 'sem data de cadastro'}
          </p>
        </div>
        <Button variant="outline" size="sm" className="h-8 shrink-0 text-xs" onClick={onFechar} title="Fechar (esc)">
          Fechar
        </Button>
      </header>

      <div className="flex-1 overflow-y-auto" data-contract="superadmin.negocios.drawer">
        {d.sinal.conferir && <AvisoConferir />}
        <SecaoOffice id={d.id} sistema={d.sistema} bloqueado={d.bloqueado} sinal={d.sinal} maquinas={d.maquinas} />
        <Secao titulo="Assinatura">
          <div className="flex flex-col gap-2">
            <Linha rotulo="Situação" valor={vigente ? <Badge variant={tomDaAssinatura(vigente.situacao)}>{vigente.situacao}</Badge> : 'Sem assinatura'} />
            <Linha rotulo="Pacote" valor={vigente?.pacote} />
            <Linha rotulo="Vigência" valor={vigente?.inicio ? `${vigente.inicio} → ${vigente.fim ?? 'sem fim'}` : null} />
            <Linha rotulo="Última venda" valor={d.ultima_venda ?? 'nunca vendeu'} />
            {d.pessoas && <Linha rotulo="Pessoas atendidas" valor={textoDePessoas(d.pessoas)} />}
          </div>
          <p className="mt-3 rounded border bg-muted/40 px-3 py-2 text-[11px] leading-relaxed text-muted-foreground">
            O <strong>valor</strong> desta assinatura não aparece aqui: a cobrança recorrente vive
            em <code>rb_subscriptions</code>, ligada ao contato do CRM, e não há vínculo com o
            negócio — casar por nome acerta 4 de 109. Mostrar valor errado é pior que não mostrar.
          </p>
        </Secao>

        <Secao titulo="Uso contra o limite do pacote">
          <div className="flex flex-col gap-3">
            {d.uso.map((u) => (
              <Uso key={u.rotulo} item={u} />
            ))}
          </div>
        </Secao>

        <Secao titulo="Dono e contato">
          <div className="flex flex-col gap-2">
            <Linha rotulo="Dono" valor={d.dono} />
            <Linha rotulo="E-mail" valor={d.email} />
            <Linha rotulo="Celular" valor={d.fone_dono} />
            <Linha rotulo="Telefone do negócio" valor={d.fone_negocio} />
            <Linha rotulo="Acesso" valor={d.ativo ? 'Ativo' : 'Inativo'} />
          </div>
        </Secao>

        <Secao titulo="Histórico de assinaturas">
          {d.historico.length === 0 ? (
            <p className="text-xs text-muted-foreground">Nunca assinou — só cadastro.</p>
          ) : (
            <ul className="flex flex-col gap-2.5">
              {d.historico.map((h) => (
                <li key={h.id} className="flex items-start justify-between gap-3">
                  <div className="flex min-w-0 flex-col">
                    <span className="text-xs font-medium">{h.pacote ?? 'sem pacote'}</span>
                    <span className="text-[11px] text-muted-foreground">
                      {h.inicio ?? '—'} a {h.fim ?? '—'}
                      {h.fim_teste ? ` · teste até ${h.fim_teste}` : ''}
                    </span>
                    {(h.pago_via || h.transacao) && (
                      <span className="text-[11px] text-muted-foreground">
                        {[h.pago_via && `pago via ${h.pago_via}`, h.transacao && `transação ${h.transacao}`].filter(Boolean).join(' · ')}
                      </span>
                    )}
                    {h.lancada_em && (
                      <span className="text-[11px] text-muted-foreground">
                        lançada em {h.lancada_em}
                        {h.lancada_por ? ` por ${h.lancada_por}` : ''}
                      </span>
                    )}
                  </div>
                  <Badge variant={tomDaAssinatura(h.situacao)}>{h.situacao}</Badge>
                </li>
              ))}
            </ul>
          )}
        </Secao>

        <SecaoCadastro cadastro={d.cadastro} />
        <SecaoLocais locais={d.locais} />
        <SecaoUsuarios usuarios={d.usuarios} />
        {d.regras?.length ? <SecaoRegras key={d.id} id={d.id} regras={d.regras} /> : null}
      </div>

      {/* Rodapé do protótipo (NegocioDrawer): a ação de assinatura fica fixa, fora da rolagem. */}
      <footer className="flex justify-end gap-2 border-t px-5 py-3" data-contract="superadmin.negocios.drawer-rodape">
        <Button variant="outline" className="min-h-11" onClick={() => setAssinar(true)}>
          Adicionar assinatura
        </Button>
        {/* Entrar é só pelo Suporte, que pede o motivo e registra o acesso (ADR 0305). */}
        {d.suporte && (
          <Button className="min-h-11" onClick={() => router.visit(`/suporte/empresas/${d.id}`)}>
            Entrar pelo suporte
          </Button>
        )}
      </footer>
      <AdicionarAssinatura negocio={{ id: d.id, nome: d.nome }} opcoes={d.opcoes_assinatura} aberto={assinar} onFechar={() => setAssinar(false)} />
    </Casca>
  );
}

NegociosIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default NegociosIndex;
