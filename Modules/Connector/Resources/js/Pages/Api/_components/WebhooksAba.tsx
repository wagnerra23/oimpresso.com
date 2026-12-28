// Aba Webhooks do painel do Conector (US-CONN-021 · UC-CONN-30 a 38).
// Âncora de design: prototipo-ui/cowork/Wagner/connector-webhooks.jsx. Destinos e avisos são só da
// empresa ativa; o segredo aparece uma vez, num bloco que fica até a pessoa fechar.
import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Copy, MoreHorizontal } from 'lucide-react';
import { toast } from 'sonner';
import {
  AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent,
  AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Inline, Stack } from '@/Components/layout';
import EmptyState from '@/Components/shared/EmptyState';

export interface Destino { id: number; empresa: string; url: string; avisa: string[]; ativo: boolean; criado: string | null; ultimo_aviso: string | null }
export interface Aviso { id: number; quando: string | null; aviso: string; url: string; situacao: 'pendente' | 'entregue' | 'falhou'; detalhe: string; tentativas: number; pode_reenviar?: boolean }
export interface Historico { so_falhas: boolean; ate: number; total: number; falharam: number; proximo: number | null }
export interface Webhooks { destinos: Destino[]; avisos: Aviso[]; historico?: Historico | null }
export interface EventoDeAviso { chave: string; nome: string; vai: string }
export interface SegredoDoDestino { empresa: string; url: string; segredo: string }
type Empresa = { id: number; nome: string };

const SITUACAO = {
  entregue: { nome: 'Entregue', cor: 'success' }, pendente: { nome: 'Aguardando', cor: 'warning' }, falhou: { nome: 'Não entregue', cor: 'danger' },
} as const;
const TABELA = 'w-full text-sm [&_td]:px-3 [&_td]:py-2 [&_td]:align-top [&_th]:px-3 [&_th]:py-2 [&_td:first-child]:pl-0 [&_th:first-child]:pl-0 [&_td:last-child]:pr-0 [&_th:last-child]:pr-0';
const CABECALHO = 'border-b text-left text-xs text-muted-foreground';
// No celular ficam as colunas que decidem; o resto desce para baixo do endereço.
const SO_NO_LARGO = 'hidden md:table-cell';
// Endereço longo quebra nas barras e hífens; `break-all` partia as palavras do texto em volta.
const QUEBRA = '[overflow-wrap:anywhere]';

export function WebhooksAba({ dados, eventos, empresa, demo, segredo, onFecharSegredo }: {
  dados: Webhooks; eventos: EventoDeAviso[]; empresa: Empresa; demo: boolean; segredo: SegredoDoDestino | null; onFecharSegredo: () => void;
}) {
  const [novo, setNovo] = useState(false);
  const [desativar, setDesativar] = useState<Destino | null>(null);
  const [enviando, setEnviando] = useState<number | null>(null);
  const { destinos, avisos, historico } = dados;
  // Só relê os avisos; o resto da página fica como está.
  const ver = (soFalhas: boolean, ate: number) => router.reload({ only: ['webhooks'], data: { avisos: soFalhas ? 'falhou' : undefined, ate: ate > 20 ? ate : undefined } });
  const reenviar = (id: number) => router.post(`/connector/webhooks/avisos/${id}/enviar`, {}, { preserveScroll: true, onStart: () => setEnviando(id), onFinish: () => setEnviando(null) });

  if (demo) {
    return <div data-contract="webhook-vazio"><EmptyState title="Webhooks desligados na demonstração" description="Neste ambiente nenhum destino é listado nem cadastrado." /></div>;
  }

  return (
    <Stack gap={6}>
      {segredo && <SegredoUmaVez segredo={segredo} onFechar={onFecharSegredo} />}

      {destinos.length === 0 ? (
        <div data-contract="webhook-vazio">
          <EmptyState title="Nenhum destino cadastrado"
            description="Cadastre o endereço de outro sistema para ele ser avisado assim que algo acontecer aqui, sem ficar consultando a API."
            action={<Button onClick={() => setNovo(true)}>Cadastrar destino</Button>} />
        </div>
      ) : (
        <>
          <section data-contract="webhook-destinos" aria-labelledby="wh-destinos">
            <Inline gap={4} align="start" justify="between" wrap>
              <div>
                <h2 id="wh-destinos" className="font-semibold">Destinos de {empresa.nome} <span className="font-mono text-xs text-muted-foreground">{destinos.length}</span></h2>
                <p className="text-xs text-muted-foreground">Outros sistemas que são avisados quando algo acontece nesta empresa.</p>
              </div>
              <Button onClick={() => setNovo(true)}>Cadastrar destino</Button>
            </Inline>
            <table className={`mt-2 ${TABELA}`}>
              <thead><tr className={CABECALHO}>
                <th>Endereço</th><th className={SO_NO_LARGO}>Avisa quando</th><th className={SO_NO_LARGO}>Situação</th><th className={SO_NO_LARGO}>Último aviso</th><th className={SO_NO_LARGO}>Criado</th><th><span className="sr-only">Ações</span></th>
              </tr></thead>
              <tbody>{destinos.map((d) => (
                <tr key={d.id} className="border-b">
                  <td><span className={`${QUEBRA} font-mono text-xs`}>{d.url}</span>
                    <p className="mt-1 text-xs text-muted-foreground md:hidden">{d.avisa.join(', ')} · {d.ultimo_aviso ? `último aviso ${d.ultimo_aviso}` : 'nenhum aviso ainda'}</p>
                    <Badge className="mt-1.5 md:hidden" variant={d.ativo ? 'success' : 'neutral'}>{d.ativo ? 'Ativo' : 'Desativado'}</Badge></td>
                  <td className={SO_NO_LARGO}>{d.avisa.join(', ')}</td>
                  <td className={SO_NO_LARGO}><Badge variant={d.ativo ? 'success' : 'neutral'}>{d.ativo ? 'Ativo' : 'Desativado'}</Badge></td>
                  <td className={`${SO_NO_LARGO} tabular-nums`}>{d.ultimo_aviso ?? 'Nenhum ainda'}</td>
                  <td className={`${SO_NO_LARGO} tabular-nums`}>{d.criado}</td>
                  <td className="text-right">{d.ativo && (
                    <DropdownMenu>
                      <DropdownMenuTrigger asChild><Button variant="ghost" size="sm" className="-my-1.5" aria-label={`Ações do destino ${d.url}`}><MoreHorizontal className="size-4" /></Button></DropdownMenuTrigger>
                      <DropdownMenuContent align="end"><DropdownMenuItem className="text-destructive" onSelect={() => setDesativar(d)}>Desativar destino</DropdownMenuItem></DropdownMenuContent>
                    </DropdownMenu>
                  )}</td>
                </tr>))}</tbody>
            </table>
          </section>

          <section data-contract="webhook-entregas" aria-labelledby="wh-avisos">
            <Inline gap={4} align="start" justify="between" wrap>
              <h2 id="wh-avisos" className="font-semibold">Últimos avisos</h2>
              {historico && (historico.falharam > 0 || historico.so_falhas) && (
                <Button variant="outline" size="sm" aria-pressed={historico.so_falhas} onClick={() => ver(!historico.so_falhas, 20)}>
                  {historico.so_falhas ? 'Ver todos' : `Ver só os não entregues (${historico.falharam})`}
                </Button>
              )}
            </Inline>
            <p className="text-xs text-muted-foreground">{historico ? `${avisos.length} de ${historico.total}, do mais novo para o mais antigo.` : 'Os 20 mais recentes.'} Quando o outro sistema não responde, o envio é repetido até 5 vezes, em cerca de uma hora e meia.</p>
            {avisos.length === 0 ? <p className="mt-2 text-sm">{historico?.so_falhas ? 'Nenhum aviso sem entrega.' : 'Nenhum aviso enviado ainda. O primeiro sai na próxima vez que algo escolhido acontecer.'}</p> : (
              <table className={`mt-2 ${TABELA}`}>
                <thead><tr className={CABECALHO}><th className={SO_NO_LARGO}>Quando</th><th className="w-1/2 max-md:pl-0! md:w-auto">Aviso</th><th className={SO_NO_LARGO}>Destino</th><th>Resultado</th><th className={SO_NO_LARGO}>Tentativas</th></tr></thead>
                <tbody>{avisos.map((a) => (
                  <tr key={a.id} className="border-b">
                    <td className={`${SO_NO_LARGO} whitespace-nowrap tabular-nums`}>{a.quando}</td>
                    <td className="max-md:pl-0!">{a.aviso}<p className={`mt-1 ${QUEBRA} text-xs text-muted-foreground md:hidden`}>{a.quando} · {a.url}</p></td>
                    <td className={SO_NO_LARGO}><span className={`${QUEBRA} font-mono text-xs`}>{a.url}</span></td>
                    <td><Badge variant={SITUACAO[a.situacao].cor}>{SITUACAO[a.situacao].nome}</Badge><p className="mt-1 text-xs text-muted-foreground">{a.detalhe}<span className="md:hidden"> · {a.tentativas > 5 ? a.tentativas : `${a.tentativas} de 5`}</span></p>
                      {a.pode_reenviar && <Button variant="link" size="sm" className="h-auto p-0" disabled={enviando !== null} aria-label={`Enviar de novo: ${a.aviso}`} onClick={() => reenviar(a.id)}>{enviando === a.id ? 'Enviando…' : 'Enviar de novo'}</Button>}</td>
                    <td className={`${SO_NO_LARGO} tabular-nums`}>{a.tentativas > 5 ? a.tentativas : `${a.tentativas} de 5`}</td>
                  </tr>))}</tbody>
              </table>
            )}
            {historico?.proximo && <Button className="mt-2" variant="ghost" size="sm" onClick={() => ver(historico.so_falhas, historico.proximo as number)}>Ver mais antigos</Button>}
          </section>
        </>
      )}

      <NovoDestino open={novo} onClose={() => setNovo(false)} eventos={eventos} empresa={empresa} />

      <AlertDialog open={!!desativar} onOpenChange={(v) => !v && setDesativar(null)}>
        <AlertDialogContent data-contract="webhook-desativar">
          <AlertDialogHeader>
            <AlertDialogTitle>Desativar este destino?</AlertDialogTitle>
            <AlertDialogDescription className={QUEBRA}>{desativar?.url} deixa de ser avisado, inclusive do que ainda estava na fila de envio.</AlertDialogDescription>
          </AlertDialogHeader>
          <p className="text-sm">O histórico fica. Para voltar a avisar, cadastre o endereço de novo; o segredo será outro.</p>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction variant="destructive"
              onClick={() => desativar && router.delete(`/connector/webhooks/${desativar.id}`, { preserveScroll: true })}>Desativar destino</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </Stack>
  );
}

function SegredoUmaVez({ segredo, onFechar }: { segredo: SegredoDoDestino; onFechar: () => void }) {
  async function copiar() {
    try {
      await navigator.clipboard.writeText(segredo.segredo);
      toast.success('Segredo copiado.');
    } catch {
      toast.error('Não deu para copiar. Selecione o segredo e copie.');
    }
  }

  return (
    <div role="status" data-contract="webhook-segredo" className="rounded-md border border-warning/40 bg-warning/5 p-4 text-sm">
      <Inline justify="between" align="start" gap={3}><b className={QUEBRA}>Destino cadastrado em {segredo.empresa}: {segredo.url}</b><Button variant="ghost" size="sm" onClick={onFechar}>Fechar</Button></Inline>
      <Inline gap={2} align="center" className="mt-2"><span className="text-xs text-muted-foreground">Segredo</span>
        <code className="select-all break-all font-mono">{segredo.segredo}</code>
        <Button variant="ghost" size="sm" aria-label="Copiar segredo" onClick={copiar}><Copy className="size-3.5" /></Button></Inline>
      <p className="mt-2 text-warning-fg">Esta é a única vez que o segredo aparece. Entregue a quem cuida do outro sistema: é com ele que se confere que o aviso veio mesmo daqui. Perdeu? Desative este destino e cadastre outro.</p>
    </div>
  );
}

// StoreWebhookDestinoRequest: a empresa da tela vai junto só para o servidor recusar se ela mudou em outra aba.
function NovoDestino({ open, onClose, eventos, empresa }: { open: boolean; onClose: () => void; eventos: EventoDeAviso[]; empresa: Empresa }) {
  const primeiro = eventos.slice(0, 1).map((e) => e.chave);
  const form = useForm<{ empresa_id: number; url: string; eventos: string[] }>({ empresa_id: empresa.id, url: '', eventos: primeiro });
  const [tentou, setTentou] = useState(false);
  useEffect(() => { if (open) { form.setData({ empresa_id: empresa.id, url: '', eventos: primeiro }); form.clearErrors(); setTentou(false); } }, [open]); // eslint-disable-line react-hooks/exhaustive-deps
  const url = form.data.url.trim();
  const erroUrl = url === '' ? 'Informe o endereço que recebe o aviso.' : /^https:\/\/[^\s/]+/i.test(url) ? null : 'Use um endereço completo que comece com https://';
  const erroEventos = form.data.eventos.length === 0 ? 'Escolha pelo menos um aviso.' : null;
  const doServidor = form.errors as Record<string, string | undefined>;
  const mostraUrl = doServidor.url ?? (tentou ? erroUrl : null);
  const mostraEventos = doServidor.eventos ?? doServidor['eventos.0'] ?? doServidor['eventos.1'] ?? (tentou ? erroEventos : null);

  function salvar(e: React.FormEvent) {
    e.preventDefault();
    if (erroUrl || erroEventos) { setTentou(true); return; }
    form.transform((d) => ({ ...d, url: d.url.trim() }));
    form.post('/connector/webhooks', { preserveScroll: true, onSuccess: onClose });
  }

  return (
    <Dialog open={open} onOpenChange={(v) => !v && onClose()}>
      <DialogContent className="max-h-[90dvh] overflow-y-auto" data-contract="webhook-form">
        <DialogHeader>
          <DialogTitle>Cadastrar destino</DialogTitle>
          <DialogDescription>Em {empresa.nome}. Outra empresa tem os próprios destinos.</DialogDescription>
        </DialogHeader>
        <form onSubmit={salvar} noValidate>
          <Stack gap={4}>
            {doServidor.empresa_id && <p role="alert" className="text-sm text-destructive">{doServidor.empresa_id}</p>}
            <Stack gap={1}>
              <Label htmlFor="wh-url">Endereço que recebe o aviso</Label>
              <Input id="wh-url" autoFocus type="url" inputMode="url" maxLength={500} value={form.data.url} onChange={(e) => form.setData('url', e.target.value)}
                placeholder="https://sistema.exemplo.com.br/avisos" aria-invalid={mostraUrl ? true : undefined} aria-describedby="wh-url-ajuda" />
              <p id="wh-url-ajuda" className={`text-xs ${mostraUrl ? 'text-destructive' : 'text-muted-foreground'}`}>{mostraUrl ?? 'Quem cuida do outro sistema informa esse endereço. Precisa começar com https:// e estar na internet.'}</p>
            </Stack>
            <Stack gap={2} role="group" aria-labelledby="wh-avisa">
              <b id="wh-avisa" className="text-sm font-medium">Avisa quando</b>
              {eventos.map((ev) => (
                <Inline key={ev.chave} gap={2} align="start">
                  <Checkbox id={`wh-${ev.chave}`} className="mt-0.5" checked={form.data.eventos.includes(ev.chave)}
                    onCheckedChange={(v) => form.setData('eventos', v === true ? [...form.data.eventos, ev.chave] : form.data.eventos.filter((x) => x !== ev.chave))} />
                  <div><Label variant="shadcn" htmlFor={`wh-${ev.chave}`}>{ev.nome}</Label><p className="mt-1 text-xs text-muted-foreground">Vai no aviso: {ev.vai.charAt(0).toLowerCase() + ev.vai.slice(1)}</p></div>
                </Inline>
              ))}
              {mostraEventos && <p role="alert" className="text-xs text-destructive">{mostraEventos}</p>}
            </Stack>
            <p className="text-xs text-muted-foreground">Nome, telefone e documento do cliente não vão no aviso.</p>
          </Stack>
          <DialogFooter className="mt-4">
            <Button type="button" variant="ghost" onClick={onClose}>Cancelar</Button>
            <Button type="submit" disabled={form.processing}>{form.processing ? 'Cadastrando…' : 'Cadastrar'}</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
