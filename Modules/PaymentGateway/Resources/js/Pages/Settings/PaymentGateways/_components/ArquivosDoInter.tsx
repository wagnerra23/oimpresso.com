// ArquivosDoInter.tsx — a troca de arquivos com o Inter guiada, num lugar só (UC-PGCNAB-22..24).
//
// [W] 2026-12-24: "O usuário vai fazer esse processo de forma fluídica?" → prévia aprovada ("Construir a tela").
// O servidor diz o passo de hoje (Services/Cnab/Inter/InterPassoDoDia.php); aqui só se mostra e se chama as rotas que
// já existiam: gerar e baixar o envio, trazer o retorno, conferir e confirmar.
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { ArrowRight, CircleCheck, Download, ExternalLink, History, TriangleAlert } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Inline, Stack } from '@/Components/layout';
import { cn } from '@/Lib/utils';
import PassosDoInter from './PassosDoInter';
import TrazerRetornoInter from './TrazerRetornoInter';
import { dinheiro, passoInicial, qtd, quando, type PassosInter, type PassoVisivel, type RemessaInter } from '../_lib/arquivos-inter';

const SITE_DO_INTER = 'https://contadigital.bancointer.com.br';
/** Enquanto a fila aplica o retorno, a tela relê sozinha: 10 vezes, de 3 em 3 segundos. */
const RELER_MS = 3000;
const RELER_VEZES = 10;

interface Props {
  credentialId: number;
  hoje: string;
  passos: PassosInter;
  remessa: RemessaInter;
  limites: { tamanho_max_kb: number; extensoes: string[] };
  /** A conferência do arquivo que ainda espera confirmação; com ela aberta, os passos ficam só de apoio. */
  previa?: ReactNode;
  historico: ReactNode;
}

function Aviso({ tom, titulo, children }: { tom: 'atencao' | 'certo'; titulo: string; children: ReactNode }) {
  const Icone = tom === 'atencao' ? TriangleAlert : CircleCheck;
  return (
    <div role="status" className={cn('flex items-start gap-3 rounded-lg border px-4 py-3 text-sm', tom === 'atencao' ? 'border-warning/30 bg-warning-soft' : 'border-success/25 bg-success-soft')}>
      <Icone aria-hidden="true" className={cn('mt-0.5 size-[18px] shrink-0', tom === 'atencao' ? 'text-warning-fg' : 'text-success-fg')} />
      <div>
        <p className={cn('font-semibold', tom === 'atencao' ? 'text-warning-fg' : 'text-success-fg')}>{titulo}</p>
        <p className="text-foreground">{children}</p>
      </div>
    </div>
  );
}

function Quadro({ titulo, texto, children }: { titulo: string; texto: string; children?: ReactNode }) {
  return (
    <Card className="p-5 sm:p-6">
      <Stack gap={4}>
        <div>
          <h2 className="text-[17px] font-semibold tracking-tight text-foreground">{titulo}</h2>
          <p className="mt-1 text-sm text-muted-foreground">{texto}</p>
        </div>
        {children}
      </Stack>
    </Card>
  );
}

function Enviar({ credentialId, passos, remessa }: { credentialId: number; passos: PassosInter; remessa: RemessaInter }) {
  const [gerando, setGerando] = useState(false);
  const base = `/settings/payment-gateways/${credentialId}/remessa`;
  const { boletos, baixas, vencidos } = passos.enviar;
  const anterior = remessa.arquivos[0]?.nome;
  const gerar = () => {
    router.post(base, {}, {
      preserveScroll: true,
      onStart: () => setGerando(true),
      onFinish: () => setGerando(false),
      onSuccess: (pagina) => {
        const novo = (pagina.props as { remessa?: RemessaInter | null }).remessa?.arquivos[0]?.nome;
        if (novo && novo !== anterior) window.location.assign(`${base}/${novo}`); // download: não sai da página
      },
    });
  };
  if (boletos + baixas === 0) {
    return vencidos === 0
      ? <Quadro titulo="Nada para enviar ao banco" texto="Quando um boleto novo for emitido, ele aparece aqui para ir no próximo arquivo." />
      : (
        <Quadro titulo={`${qtd(vencidos, 'boleto venceu', 'boletos venceram')} na fila`} texto="O vencimento passou antes de o arquivo ir ao banco. Tire da fila e gere outro boleto com vencimento novo.">
          <div><Button type="button" className="max-sm:w-full" onClick={gerar} disabled={gerando}>Tirar da fila</Button></div>
        </Quadro>
      );
  }
  const linhas = [
    { t: 'Gere e baixe o arquivo do dia', d: 'Gerar não envia nada ao banco.', acao: (
      <Button type="button" className="max-sm:w-full" onClick={gerar} disabled={gerando}><Download aria-hidden="true" />{gerando ? 'Gerando…' : 'Gerar e baixar'}</Button>
    ) },
    { t: 'Suba o arquivo no site do Inter', d: 'É o mesmo arquivo que você acabou de baixar.', acao: (
      <Button variant="outline" className="max-sm:w-full" asChild><a href={SITE_DO_INTER} target="_blank" rel="noreferrer">Abrir o Inter<ExternalLink aria-hidden="true" /></a></Button>
    ) },
    { t: 'Volte aqui com o arquivo de retorno', d: 'Depois de gerar, esta tela passa sozinha para o passo 2 e espera por ele.', acao: null },
  ];

  return (
    <Quadro
      titulo={boletos > 0 ? `Envie ${boletos === 1 ? 'o boleto' : `os ${boletos} boletos`} ao Inter` : 'Peça os cancelamentos ao Inter'}
      texto={boletos > 0 ? 'Um arquivo só leva todos. O cliente recebe o boleto depois que o banco confirmar.' : 'Eles vão no arquivo do dia, como os boletos.'}
    >
      {vencidos > 0 && (
        <p className="text-sm text-warning-fg">{qtd(vencidos, 'boleto venceu', 'boletos venceram')} antes de ir ao banco e não entra{vencidos === 1 ? '' : 'm'} no arquivo.</p>
      )}
      <ol className="divide-y divide-border border-t border-border">
        {linhas.map((l, i) => (
          <li key={l.t} className="flex flex-wrap items-center gap-x-3.5 gap-y-3 py-3.5 last:pb-0">
            <span aria-hidden="true" className="grid size-5 shrink-0 place-items-center rounded-full border border-border bg-muted text-[11px] font-semibold text-muted-foreground">{i + 1}</span>
            <span className="min-w-0 flex-1 text-sm">
              <span className="block font-medium text-foreground">{l.t}</span>
              <span className="block text-xs text-muted-foreground">{l.d}</span>
            </span>
            {l.acao}
          </li>
        ))}
      </ol>
    </Quadro>
  );
}

function Corrigir({ passos }: { passos: PassosInter }) {
  const { total, itens } = passos.recusados;
  return (
    <Quadro
      titulo={total === 1 ? 'Falta corrigir 1 boleto' : `Falta corrigir ${total} boletos`}
      texto={passos.reemissao_automatica
        ? 'Corrija o que o motivo diz. As mensalidades voltam sozinhas para o passo 1 na rotina da manhã; nas outras cobranças, gere o boleto de novo.'
        : 'Corrija o que o motivo diz e gere o boleto de novo. Ele volta para o passo 1.'}
    >
      <ul className="divide-y divide-border rounded-md border border-border text-sm" aria-label="Boletos recusados">
        {itens.map((r) => (
          <li key={r.cobranca_id} className="flex flex-wrap items-center gap-x-4 gap-y-1 px-3 py-2.5">
            <span className="min-w-0 flex-1">
              <span className="block truncate font-medium text-foreground">{r.cliente ?? 'Sem nome'}</span>
              <span className="block text-xs text-destructive-fg">{r.motivo}</span>
            </span>
            <span className="tabular-nums text-foreground">{dinheiro(r.valor_centavos)}</span>
            {r.contato_id && (
              <Button variant="outline" size="sm" asChild>
                <a href={`/contacts/${r.contato_id}`} aria-label={`Corrigir o cadastro de ${r.cliente ?? 'sem nome'}`}>Corrigir<ArrowRight aria-hidden="true" /></a>
              </Button>
            )}
          </li>
        ))}
      </ul>
      {total > itens.length && <p className="text-xs text-muted-foreground">Mostrando os {itens.length} mais recentes de {total}.</p>}
    </Quadro>
  );
}

const RETORNO: Record<'confirmar' | 'pagamentos', { titulo: string; texto: string }> = {
  confirmar: { titulo: 'Traga a confirmação do banco', texto: 'Baixe o arquivo de retorno no site do Inter e traga para cá. É ele que traz a linha digitável de cada boleto.' },
  pagamentos: { titulo: 'Traga o retorno de hoje', texto: 'Baixe o arquivo no site do Inter e traga para cá. A tela mostra quem pagou antes de dar baixa.' },
};

export default function ArquivosDoInter({ credentialId, hoje, passos, remessa, limites, previa, historico }: Props) {
  const [aberto, setAberto] = useState<PassoVisivel>(passoInicial(passos.passo));
  const [verAnteriores, setVerAnteriores] = useState(false);
  // O passo mudou no servidor (gerou o arquivo, aplicou o retorno): a tela acompanha.
  const [passoVisto, setPassoVisto] = useState(passos.passo);
  if (passoVisto !== passos.passo) {
    setPassoVisto(passos.passo);
    setAberto(passoInicial(passos.passo));
  }

  const vezes = useRef(0);
  useEffect(() => {
    if (!passos.aplicando) { vezes.current = 0; return; }
    const t = setInterval(() => {
      vezes.current += 1;
      if (vezes.current >= RELER_VEZES) clearInterval(t);
      router.reload({ only: ['passos', 'remessa', 'uploads'] });
    }, RELER_MS);
    return () => clearInterval(t);
  }, [passos.aplicando]);

  const ultimoArquivo = remessa.arquivos[0];
  const { ultimo_retorno: ultimo, recusados } = passos;
  const semPendencia = aberto === 'pagamentos' && !passos.falta_retorno;

  return (
    <Stack gap={4}>
      {passos.aplicando ? (
        <Aviso tom="certo" titulo="Aplicando o retorno">Os números desta tela se atualizam em alguns segundos.</Aviso>
      ) : passos.falta_retorno && !previa ? (
        <Aviso tom="atencao" titulo="Falta o retorno de hoje">Os lembretes de hoje esperam por ele, para não cobrar quem já pagou.</Aviso>
      ) : passos.retorno_de_hoje && !previa && passos.passo !== 'enviar' && passos.passo !== 'confirmar' ? (
        <Aviso tom="certo" titulo="Retorno de hoje aplicado">{ultimo && ultimo.qtd_paga > 0
          ? `${qtd(ultimo.qtd_paga, 'pagamento baixado', 'pagamentos baixados')}. Os lembretes de hoje estão liberados.`
          : 'Nenhum pagamento novo. Os lembretes de hoje estão liberados.'}</Aviso>
      ) : null}

      {previa}
      <PassosDoInter passos={passos} aberto={aberto} onAbrir={setAberto} />

      {!previa && aberto === 'enviar' && <Enviar credentialId={credentialId} passos={passos} remessa={remessa} />}
      {!previa && recusados.total > 0 && (aberto === 'confirmar' || semPendencia) && <Corrigir passos={passos} />}
      {!previa && aberto === 'confirmar' && passos.confirmar.boletos === 0 && recusados.total === 0 && (
        <Quadro titulo="Nenhum boleto esperando o banco" texto="Depois de enviar um arquivo ao Inter, é aqui que a confirmação dele entra." />
      )}
      {!previa && (aberto === 'pagamentos' || (aberto === 'confirmar' && passos.confirmar.boletos > 0)) && (
        <Quadro {...(semPendencia
          ? { titulo: passos.passo === 'vazio' ? 'Nenhum boleto por aqui ainda' : 'Amanhã, traga o retorno cedo', texto: passos.passo === 'vazio'
            ? 'Os boletos emitidos nesta conta aparecem no passo 1. Se você já tem um arquivo do Inter, traga para cá.'
            : 'Se faltar, o aviso aparece aqui e em Cobrança. Chegou outro arquivo hoje? Pode trazer.' }
          : RETORNO[aberto])}
        >
          <TrazerRetornoInter credentialId={credentialId} limites={limites} />
        </Quadro>
      )}

      <Card className="gap-0 p-0">
        <Inline gap={2} wrap className="px-4 py-2.5 text-sm">
          <History aria-hidden="true" className="size-4 shrink-0 text-muted-foreground" />
          <span className="min-w-0 flex-1 text-foreground">
            {aberto === 'pagamentos'
              ? ultimo ? `Último retorno: ${quando(ultimo.em, hoje)}, ${ultimo.qtd_paga === 0 ? 'sem pagamentos' : `com ${qtd(ultimo.qtd_paga, 'pagamento', 'pagamentos')}`}.` : 'Nenhum retorno aplicado ainda.'
              : ultimoArquivo ? `Último arquivo gerado: ${quando(ultimoArquivo.gerado_em, hoje)}.` : 'Nenhum arquivo gerado ainda.'}
          </span>
          {aberto !== 'pagamentos' && ultimoArquivo && (
            <Button variant="link" size="sm" asChild>
              <a href={`/settings/payment-gateways/${credentialId}/remessa/${ultimoArquivo.nome}`} aria-label={`Baixar ${ultimoArquivo.nome} de novo`}>Baixar de novo</a>
            </Button>
          )}
          <Button type="button" variant="link" size="sm" aria-expanded={verAnteriores} onClick={() => setVerAnteriores((v) => !v)}>
            {verAnteriores ? 'Fechar' : 'Ver anteriores'}
          </Button>
        </Inline>
        {verAnteriores && (
          <Stack gap={4} className="border-t border-border p-4">
            {remessa.arquivos.length > 0 && (
              <div>
                <h3 className="mb-2 text-sm font-semibold text-foreground">Arquivos gerados</h3>
                <ul className="divide-y divide-border rounded-md border border-border text-sm" aria-label="Arquivos gerados">
                  {remessa.arquivos.map((a) => (
                    <li key={a.nome} className="flex items-center justify-between gap-3 px-3 py-1.5">
                      <span className="min-w-0 truncate text-foreground">{a.nome} <span className="text-xs text-muted-foreground">{quando(a.gerado_em, hoje)}</span></span>
                      <Button variant="link" size="sm" asChild><a href={`/settings/payment-gateways/${credentialId}/remessa/${a.nome}`} aria-label={`Baixar ${a.nome}`}>Baixar</a></Button>
                    </li>
                  ))}
                </ul>
              </div>
            )}
            <div>
              <h3 className="mb-2 text-sm font-semibold text-foreground">Retornos trazidos</h3>
              {historico}
            </div>
          </Stack>
        )}
      </Card>
    </Stack>
  );
}
