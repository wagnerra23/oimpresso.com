// Painel da produção na gaveta da venda (US-SELL-083 · UC-SH-01..04).
// Nasce fechado, numa linha (quantas OS, quantas prontas, se "Entregue" está travado): aberto, ele
// empurrava os itens da venda para baixo da dobra. Abre sozinho quando a arte pede a loja (ajuste ou link vencido).
// Para a venda que tem OS do PCP: cada OS com a etapa, a prova da arte com "Gerar link da prova",
// o material já baixado e se "Entregue" está travado por OS por terminar. Busca
// GET /sells/{id}/producao (só leitura). Venda sem OS, sem a Produção ou erro: não mostra nada.
//
// O link da prova é gerado pelo endpoint da própria Produção (AprovacaoArteController), nunca aqui.
// A loja copia o link ou abre o WhatsApp dela com a mensagem pronta: nada sai sozinho para o cliente
// (o envio automático da Produção fica na flag dela, desligada por padrão).
import { useCallback, useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { AlertTriangle, CheckCircle2, ChevronDown, Copy, ExternalLink, Factory, Link2, Loader2 } from 'lucide-react';

import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';

type EstadoArte = 'sem_prova' | 'aguardando' | 'vencida' | 'ajuste' | 'aprovada';
type AcaoProva = 'solicitar' | 'reenviar' | 'nova_prova';

interface Arte {
  estado: EstadoArte;
  versao: number | null;
  expira_em: string | null;
  comentario: string | null;
  acao: AcaoProva | null;
  programacao_id: number | null;
}

interface Material {
  variation_id: number;
  nome: string;
  unidade: string | null;
  quantidade: string;
}

interface Os {
  id: number;
  numero: string;
  produto: string | null;
  quantidade: string;
  situacao: string | null;
  situacao_nome: string | null;
  etapa_atual: string | null;
  etapas_total: number;
  etapas_feitas: number;
  prazo: string | null;
  arte: Arte;
  material: Material[];
}

interface Painel {
  disponivel: boolean;
  ordens: Os[];
  entregue: { bloqueado: boolean; total: number; prontas: number; motivo: string | null };
  pode_gerar_prova: boolean;
}

interface LinkGerado {
  link: string;
  expira_em: string;
  whatsapp: { enviado: boolean; motivo: string | null } | null;
}

export interface ProducaoDaVendaProps {
  transactionId: number;
  enabled?: boolean;
  numeroVenda?: string | null;
  nomeCliente?: string | null;
  celularCliente?: string | null;
}

function csrf(): string {
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

const dataBR = (iso: string | null) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : '');

/** Celular do cadastro → número do wa.me (com DDI). Sem número válido, o WhatsApp abre para escolher o contato. */
function linkWhatsApp(celular: string | null | undefined, texto: string): string {
  const digitos = (celular ?? '').replace(/\D/g, '').replace(/^0+/, '');
  const numero = digitos.length < 10 ? '' : digitos.length <= 11 ? `55${digitos}` : digitos;
  return `https://wa.me/${numero}?text=${encodeURIComponent(texto)}`;
}

function rotuloDaArte(a: Arte): { texto: string; tom: 'neutral' | 'warning' | 'success' | 'danger' } {
  const v = a.versao ? ` (versão ${a.versao})` : '';
  switch (a.estado) {
    case 'aguardando':
      return { texto: `Esperando o cliente${v}${a.expira_em ? `, link vale até ${dataBR(a.expira_em)}` : ''}`, tom: 'warning' };
    case 'vencida':
      return { texto: `Link vencido sem resposta${v}`, tom: 'danger' };
    case 'ajuste':
      return { texto: `Cliente pediu ajuste${v}`, tom: 'danger' };
    case 'aprovada':
      return { texto: `Arte aprovada${v}`, tom: 'success' };
    default:
      return { texto: 'Prova ainda não enviada', tom: 'neutral' };
  }
}

async function carregar(id: number, sinal: AbortSignal): Promise<Painel | null> {
  const res = await fetch(`/sells/${id}/producao`, {
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    signal: sinal,
  });
  if (!res.ok) return null;
  return (await res.json().catch(() => null)) as Painel | null;
}

export function ProducaoDaVenda({ transactionId, enabled = true, numeroVenda, nomeCliente, celularCliente }: ProducaoDaVendaProps) {
  const [painel, setPainel] = useState<Painel | null>(null);
  const [versao, setVersao] = useState(0);
  const [aberto, setAberto] = useState<boolean | null>(null); // null: a pessoa ainda não escolheu
  const recarregar = useCallback(() => setVersao((n) => n + 1), []);

  useEffect(() => {
    if (!transactionId || !enabled) return;
    const ctrl = new AbortController();
    carregar(transactionId, ctrl.signal)
      .then(setPainel)
      .catch(() => setPainel(null));
    return () => ctrl.abort();
  }, [transactionId, enabled, versao]);

  useEffect(() => {
    setPainel(null);
    setAberto(null);
  }, [transactionId]); // outra venda: o painel anterior some na hora

  if (!painel || !painel.disponivel || painel.ordens.length === 0) return null;

  const { entregue } = painel;
  const arteEspera = painel.ordens.some((os) => os.arte.estado === 'ajuste' || os.arte.estado === 'vencida');
  const mostra = aberto ?? arteEspera;

  return (
    <section data-contract="producao-da-venda" aria-labelledby={`producao-venda-${transactionId}`}>
      <h3 id={`producao-venda-${transactionId}`} className="m-0">
        <Inline asChild gap={2} className="w-full cursor-pointer rounded-md border border-border bg-card px-3 py-2 text-left text-xs text-muted-foreground hover:border-primary max-sm:min-h-11">
        <button type="button" aria-expanded={mostra} onClick={() => setAberto(!mostra)}>
          <Factory size={13} className="shrink-0" aria-hidden="true" />
          <span className="min-w-0">
            <b className="mr-2 font-semibold text-foreground">Produção ({painel.ordens.length} OS)</b>
            {entregue.total > 0 && !mostra && (
              <span className={entregue.bloqueado ? 'text-warning-fg' : undefined}>
                {entregue.prontas} de {entregue.total} {entregue.total === 1 ? 'pronta' : 'prontas'}
                {entregue.bloqueado ? ' · "Entregue" travado' : ''}
              </span>
            )}
          </span>
          <ChevronDown size={14} className={'ml-auto shrink-0 transition-transform' + (mostra ? ' rotate-180' : '')} aria-hidden="true" />
        </button>
        </Inline>
      </h3>

      {mostra && (
      <div className="mt-2">
      {entregue.total > 0 && (
        <Inline
          role="status"
          align="start"
          className={
            'mb-2 rounded-md border px-3 py-2 text-xs ' +
            (entregue.bloqueado
              ? 'border-warning/20 bg-warning-soft text-warning-fg'
              : entregue.prontas >= entregue.total
                ? 'border-success/20 bg-success-soft text-success-fg'
                : 'border-border bg-muted/30 text-muted-foreground')
          }
        >
          {entregue.bloqueado ? (
            <AlertTriangle size={14} className="mt-0.5 shrink-0" aria-hidden="true" />
          ) : (
            <CheckCircle2 size={14} className="mt-0.5 shrink-0" aria-hidden="true" />
          )}
          <span>
            {entregue.bloqueado
              ? `"Entregue" travado: ${entregue.prontas} de ${entregue.total} OS prontas. A venda só passa para Entregue com todas prontas.`
              : `${entregue.prontas} de ${entregue.total} OS prontas.`}
          </span>
        </Inline>
      )}

      <ul className="space-y-2">
        {painel.ordens.map((os) => (
          <CartaoDaOs
            key={os.id}
            os={os}
            podeGerarProva={painel.pode_gerar_prova}
            numeroVenda={numeroVenda}
            nomeCliente={nomeCliente}
            celularCliente={celularCliente}
            onMudou={recarregar}
          />
        ))}
      </ul>
      </div>
      )}
    </section>
  );
}

function CartaoDaOs({
  os,
  podeGerarProva,
  numeroVenda,
  nomeCliente,
  celularCliente,
  onMudou,
}: {
  os: Os;
  podeGerarProva: boolean;
  numeroVenda?: string | null;
  nomeCliente?: string | null;
  celularCliente?: string | null;
  onMudou: () => void;
}) {
  const arte = rotuloDaArte(os.arte);

  return (
    <li className="rounded-md border border-border p-3 text-sm" data-os={os.id}>
      <Inline wrap justify="between">
        <p className="min-w-0 font-medium text-foreground">
          {os.numero}
          {os.produto ? <span className="text-muted-foreground"> · {os.produto}</span> : null}
        </p>
        {os.situacao_nome && <Badge variant="neutral">{os.situacao_nome}</Badge>}
      </Inline>

      <p className="mt-1 text-xs text-muted-foreground">
        {os.etapa_atual ? `Etapa: ${os.etapa_atual}` : os.etapas_total > 0 ? 'Todas as etapas feitas' : 'Sem etapas no roteiro'}
        {os.etapas_total > 0 ? ` · ${os.etapas_feitas} de ${os.etapas_total} feitas` : ''}
        {os.prazo ? ` · prazo ${dataBR(os.prazo)}` : ''}
      </p>

      <Inline wrap className="mt-2">
        <Badge variant={arte.tom}>{arte.texto}</Badge>
        {os.arte.estado === 'ajuste' && os.arte.comentario && (
          <span className="text-xs text-muted-foreground">“{os.arte.comentario}”</span>
        )}
      </Inline>

      {podeGerarProva && os.arte.acao && (
        <AcaoDaProva
          os={os}
          numeroVenda={numeroVenda}
          nomeCliente={nomeCliente}
          celularCliente={celularCliente}
          onMudou={onMudou}
        />
      )}

      <div className="mt-2 text-xs">
        <p className="font-medium text-muted-foreground">Material usado</p>
        {os.material.length === 0 ? (
          <p className="text-muted-foreground">Nenhum material baixado ainda.</p>
        ) : (
          <ul className="mt-0.5 space-y-0.5">
            {os.material.map((m) => (
              <Inline asChild key={m.variation_id} align="stretch" justify="between">
                <li>
                  <span className="truncate text-foreground" title={m.nome}>{m.nome}</span>
                  <span className="shrink-0 tabular-nums text-foreground">
                    {m.quantidade}
                    {m.unidade ? ` ${m.unidade}` : ''}
                  </span>
                </li>
              </Inline>
            ))}
          </ul>
        )}
      </div>
    </li>
  );
}

/** "Gerar link da prova": chama o endpoint da Produção; o link volta para a loja copiar ou abrir o WhatsApp. */
function AcaoDaProva({
  os,
  numeroVenda,
  nomeCliente,
  celularCliente,
  onMudou,
}: {
  os: Os;
  numeroVenda?: string | null;
  nomeCliente?: string | null;
  celularCliente?: string | null;
  onMudou: () => void;
}) {
  const acao = os.arte.acao as AcaoProva;
  const pedeArquivo = acao === 'solicitar' || acao === 'nova_prova';
  const [abrir, setAbrir] = useState(false);
  const [arquivo, setArquivo] = useState('');
  const [enviando, setEnviando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const [gerado, setGerado] = useState<LinkGerado | null>(null);
  const [copiado, setCopiado] = useState(false);
  const idCampo = `prova-venda-${os.id}`;

  async function gerar(corpo: { programacao_id?: number; arquivo?: string }) {
    setEnviando(true);
    setErro(null);
    try {
      const url =
        acao === 'solicitar' ? `/producao/ordens/${os.id}/aprovacao-arte` : `/producao/ordens/${os.id}/aprovacao-arte/reenviar`;
      const res = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': csrf(),
        },
        body: JSON.stringify(corpo),
      });
      const json = (await res.json().catch(() => null)) as (LinkGerado & { mensagem?: string; message?: string }) | null;
      if (!res.ok || !json?.link) {
        setErro(json?.mensagem ?? json?.message ?? 'Não foi possível gerar o link da prova.');
        return;
      }
      setGerado({ link: json.link, expira_em: json.expira_em, whatsapp: json.whatsapp ?? null });
      setAbrir(false);
      onMudou();
    } catch {
      setErro('Não foi possível gerar o link da prova.');
    } finally {
      setEnviando(false);
    }
  }

  function submeter(e: FormEvent) {
    e.preventDefault();
    const corpo: { programacao_id?: number; arquivo: string } = { arquivo: arquivo.trim() };
    if (acao === 'solicitar' && os.arte.programacao_id) corpo.programacao_id = os.arte.programacao_id;
    void gerar(corpo);
  }

  async function copiar(link: string) {
    try {
      await navigator.clipboard.writeText(link);
      setCopiado(true);
    } catch {
      setCopiado(false);
    }
  }

  const rotulo = acao === 'nova_prova' ? 'Enviar nova prova' : acao === 'reenviar' ? 'Gerar link novo' : 'Gerar link da prova';
  const primeiroNome = (nomeCliente ?? '').trim().split(/\s+/)[0] ?? '';
  const mensagem = gerado
    ? `${primeiroNome ? `Olá, ${primeiroNome}!` : 'Olá!'} A prova da arte do seu pedido${numeroVenda ? ` ${numeroVenda}` : ''} está pronta. ` +
      `Veja e aprove por aqui (ou peça ajuste): ${gerado.link}\nO link vale até ${dataBR(gerado.expira_em)}.`
    : '';

  return (
    <div className="mt-2 space-y-2">
      {!gerado && (
        <Button
          type="button"
          size="sm"
          variant="outline"
          disabled={enviando}
          onClick={() => (pedeArquivo ? setAbrir((v) => !v) : void gerar({}))}
        >
          {enviando ? <Loader2 className="animate-spin" aria-hidden="true" /> : <Link2 aria-hidden="true" />}
          {rotulo}
        </Button>
      )}

      {abrir && !gerado && (
        <Inline asChild wrap align="end">
          <form onSubmit={submeter}>
            <Stack asChild gap={1} className="min-w-0 flex-[1_1_240px] text-xs text-muted-foreground">
              <label htmlFor={idCampo}>
                Link do arquivo da prova
                <Input
                  id={idCampo}
                  type="url"
                  required
                  autoFocus
                  value={arquivo}
                  onChange={(e) => setArquivo(e.target.value)}
                  placeholder="https://drive.exemplo.com/prova.pdf"
                />
              </label>
            </Stack>
            <Button size="sm" type="submit" disabled={enviando}>
              Gerar link
            </Button>
            <Button size="sm" type="button" variant="ghost" onClick={() => setAbrir(false)}>
              Cancelar
            </Button>
          </form>
        </Inline>
      )}

      {acao === 'reenviar' && !gerado && (
        <p className="text-xs text-muted-foreground">O link anterior deixa de valer quando você gera um novo.</p>
      )}

      {erro && (
        <p className="text-xs text-destructive" role="alert">
          {erro}
        </p>
      )}

      {gerado && (
        <div className="space-y-2 rounded-md border border-border bg-muted/30 p-2 text-xs" role="status">
          {gerado.whatsapp?.enviado ? (
            <p>A Produção mandou o link ao cliente pelo WhatsApp da empresa.</p>
          ) : (
            <p>Link gerado. Mande ao cliente você mesmo:</p>
          )}
          <code className="block break-all text-foreground">{gerado.link}</code>
          <Inline wrap align="stretch">
            <Button type="button" size="xs" variant="outline" onClick={() => void copiar(gerado.link)}>
              <Copy aria-hidden="true" />
              {copiado ? 'Copiado' : 'Copiar link'}
            </Button>
            <Button type="button" size="xs" variant="outline" asChild>
              <a href={linkWhatsApp(celularCliente, mensagem)} target="_blank" rel="noopener noreferrer">
                <ExternalLink aria-hidden="true" />
                Abrir no WhatsApp
              </a>
            </Button>
          </Inline>
        </div>
      )}
    </div>
  );
}
