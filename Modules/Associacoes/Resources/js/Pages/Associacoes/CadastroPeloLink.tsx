// @memcofre
//   tela: /associacoes/{id}/cadastro-pelo-link
//   module: Associacoes
//   stories: US-ASSOC-034 (UC-ACQ-01..02) · E1-01
//   permissao: associacoes.access + associacoes.editar + alcance sobre a associação
//
// O cartaz do cadastro em 30 segundos (PR E1 · ADR 0478): o QR e o link que a associação imprime,
// cola na sede ou manda no grupo do WhatsApp. Imprimir sai só o cartaz (print:hidden no resto).
// Trocar o link é irreversível para o cartaz antigo, então pede um segundo toque no mesmo lugar —
// nada de diálogo "tem certeza?".
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, Copy, Phone, Printer, RefreshCw, Smartphone } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import QRCode from 'react-qr-code';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { primeiroErro } from './_components/ConfirmarAcao';
import { ErroDaAcao } from './_components/ErroDaAcao';

interface Props {
  associacao: { id: number; nome: string; sigla: string | null; cidade: string };
  url: string;
  pode_receber: boolean;
  /** Pediram para entrar e ainda não confirmaram pelo WhatsApp. */
  aguardando?: { id: number; nome: string; celular: string; cidade: string; pediu_em: string; vale_ate: string }[];
}

const PASSOS = [
  'A pessoa aponta a câmera do celular para o QR.',
  'Escreve nome, celular e cidade e marca os aceites.',
  'Recebe no WhatsApp o link e o PIN para confirmar; só então entra na associação.',
];

export default function CadastroPeloLink({ associacao, url, pode_receber, aguardando = [] }: Props) {
  const [copiado, setCopiado] = useState(false);
  const [trocar, setTrocar] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const [erroTroca, setErroTroca] = useState<string | null>(null);
  const nome = associacao.sigla ?? associacao.nome;
  const copiar = async () => {
    try {
      await navigator.clipboard.writeText(url);
      setErro(null);
      setCopiado(true);
      window.setTimeout(() => setCopiado(false), 2500);
    } catch {
      setCopiado(false);
      setErro('O navegador não deixou copiar. Selecione o endereço embaixo do QR e copie à mão.');
    }
  };

  return (
    <div data-screen-label="Associação · Cadastro pelo link">
      <div className="print:hidden">
        <PageHeader
          title="Cadastro pelo link"
          subtitle={`${associacao.nome} · o associado se cadastra sozinho no celular`}
          actions={<Button variant="outline" asChild><Link href="/associacoes/associadas"><ArrowLeft className="size-4" aria-hidden="true" /> Associados</Link></Button>}
        />
      </div>
      <div className="grid gap-4 p-4 lg:grid-cols-[minmax(0,420px)_1fr]">
        <section aria-labelledby="cpl-cartaz" className="flex flex-col items-center gap-4 rounded-lg border border-border bg-card p-6 text-center print:border-0" data-contract="cartaz">
          <span className="text-sm font-medium uppercase tracking-[0.06em] text-muted-foreground">{nome}</span>
          <h2 id="cpl-cartaz" className="text-2xl font-semibold leading-tight">Faça parte da associação</h2>
          <p className="text-base text-muted-foreground">Aponte a câmera do celular. Leva menos de um minuto.</p>
          <div className="rounded-lg border border-border p-3" data-testid="qr">
            <QRCode value={url} size={220} level="M" aria-label={`QR do cadastro da ${nome}`} />
          </div>
          <p className="select-all break-all font-mono text-xs leading-relaxed text-muted-foreground">{url.replace(/^https?:\/\//, '')}</p>
        </section>

        <div className="flex flex-col gap-4 print:hidden">
          {!pode_receber && (
            <p role="status" className="rounded-lg border border-warning/40 bg-warning-soft p-3 text-sm">
              O link ainda não recebe cadastro: a associação precisa estar ativa e com o pacote ligado.
            </p>
          )}
          <section aria-labelledby="cpl-divulgar" className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4" data-contract="acoes">
            <h2 id="cpl-divulgar" className="text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground">Divulgar</h2>
            <div className="flex flex-wrap gap-2">
              <Button onClick={() => window.print()}><Printer className="size-4" aria-hidden="true" /> Imprimir cartaz</Button>
              <Button variant="outline" onClick={() => void copiar()}>
                {copiado ? <Check className="size-4" aria-hidden="true" /> : <Copy className="size-4" aria-hidden="true" />} {copiado ? 'Link copiado' : 'Copiar link'}
              </Button>
            </div>
            <span role="status" aria-live="polite" className="sr-only">{copiado ? 'Link copiado.' : ''}</span>
            <ErroDaAcao mensagem={erro} onFechar={() => setErro(null)} />
            <p className="text-sm text-muted-foreground">Mande o link no grupo do WhatsApp ou cole o cartaz na sede e nos encontros.</p>
          </section>
          <section aria-labelledby="cpl-aguardando" className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4" data-contract="aguardando">
            <h2 id="cpl-aguardando" className="text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground">Falta confirmar · {aguardando.length}</h2>
            {aguardando.length === 0 ? (
              <p className="text-sm text-muted-foreground">Ninguém esperando. Quem pede para entrar aparece aqui até confirmar pelo WhatsApp.</p>
            ) : (
              <>
                <ul className="flex flex-col divide-y divide-border">
                  {aguardando.map((p) => (
                    <li key={p.id} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                      <span className="flex min-w-0 flex-col">
                        <span className="font-medium">{p.nome}</span>
                        <span className="text-muted-foreground">{[p.cidade, `pediu em ${p.pediu_em}`, `vale até ${p.vale_ate}`].filter(Boolean).join(' · ')}</span>
                      </span>
                      <Button variant="outline" size="sm" asChild><a href={`tel:${p.celular.replace(/[^\d+]/g, '')}`} aria-label={`Ligar para ${p.nome}`}><Phone className="size-4" aria-hidden="true" /> {p.celular}</a></Button>
                    </li>
                  ))}
                </ul>
                <p className="text-sm text-muted-foreground">Não recebeu o WhatsApp? Fale com a pessoa e cadastre em <Link href="/associacoes/associadas" className="text-primary underline-offset-4 hover:underline">Associados</Link>, com o aceite dela.</p>
              </>
            )}
          </section>
          <section aria-labelledby="cpl-como" className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4" data-contract="como-funciona">
            <h2 id="cpl-como" className="flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground"><Smartphone className="size-4" aria-hidden="true" /> Como funciona</h2>
            <ol className="flex flex-col gap-2">
              {PASSOS.map((p, i) => (
                <li key={p} className="flex items-start gap-3 text-sm">
                  <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary/10 font-mono text-xs font-semibold text-primary">{i + 1}</span>
                  {p}
                </li>
              ))}
            </ol>
            <p className="text-sm text-muted-foreground">Quem já está na associação não é cadastrado de novo: o celular é conferido.</p>
          </section>
          <section aria-labelledby="cpl-trocar" className="flex flex-col gap-2 rounded-lg border border-border bg-card p-4" data-contract="trocar">
            <h2 id="cpl-trocar" className="text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground">Trocar o link</h2>
            <p className="text-sm text-muted-foreground">Use se o cartaz foi parar onde não devia. O link e o QR antigos deixam de abrir.</p>
            <div className="flex flex-wrap gap-2">
              {trocar ? (
                <>
                  <Button variant="destructive" onClick={() => { setErroTroca(null); router.post(`/associacoes/${associacao.id}/cadastro-pelo-link/trocar`, {}, { preserveScroll: true, onError: (e) => setErroTroca(primeiroErro(e)), onFinish: () => setTrocar(false) }); }}>
                    <RefreshCw className="size-4" aria-hidden="true" /> Trocar agora
                  </Button>
                  <Button variant="ghost" onClick={() => setTrocar(false)}>Manter o atual</Button>
                </>
              ) : (
                <Button variant="outline" onClick={() => setTrocar(true)}><RefreshCw className="size-4" aria-hidden="true" /> Trocar o link</Button>
              )}
            </div>
            <ErroDaAcao mensagem={erroTroca} onFechar={() => setErroTroca(null)} />
          </section>
        </div>
      </div>
    </div>
  );
}

CadastroPeloLink.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
