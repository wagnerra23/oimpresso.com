// Painel "Lembretes de cobrança" (US-FIN-071 · UC-FLX-29): o que a régua mandou, o que não
// saiu e por quê. Usado pela aba "A receber" da Visão unificada e pela Contas a Receber.
// Os dados chegam por Inertia::optional — o caller recarrega `only: ['lembretes']` ao abrir.

import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Inline } from '@/Components/layout';

export interface Lembrete {
  id: number;
  titulo_id: number;
  numero: string;
  cliente: string | null;
  vencimento: string | null;
  etapa_dias: number;
  fase: 'antes' | 'apos';
  canal: string;
  status: 'enviado' | 'nao_enviado';
  motivo: string | null;
  tarefa: boolean;
  quando: string;
}

export interface Lembretes {
  regua: { ativo: boolean; dias: number[]; dias_antes: number[]; whatsapp?: boolean };
  itens: Lembrete[];
}

// Motivos gravados pelo ReguaCobrancaJob quando o lembrete não sai.
const MOTIVOS: Record<string, string> = {
  opt_out_email: 'Cliente recusou e-mail',
  sem_email: 'Cliente sem e-mail',
  sem_contato: 'Título sem cliente',
  falha_envio: 'Falha no envio',
  pendente: 'Em processamento',
  sem_linha_digitavel: 'Boleto ainda sem linha digitável',
  pagamento_sem_destino: 'O cliente pagou: escolha o destino em Pagamentos sem destino',
  retorno_nao_lido: 'Esperando o retorno do banco de hoje',
  // WhatsApp (US-FIN-033 · US-RB-059/061): motivos do contrato AvisaClienteCobrancaWhatsapp.
  sem_canal: 'Nenhum WhatsApp conectado',
  sem_consentimento: 'Cliente recusou WhatsApp',
  sem_celular: 'Cliente sem celular',
  trava_de_envio: 'Envio automático a clientes pausado',
  sem_whatsapp: 'Módulo WhatsApp desligado',
  fallback_whatsapp: 'Enviado por e-mail porque o WhatsApp não saiu',
};

function formatDate(v: string | null) {
  if (!v) return '—';
  const [y, m, d] = v.split('-');
  return `${d}/${m}/${y}`;
}

function formatDateTime(v: string) {
  const [data, hora = ''] = v.split(' ');
  return `${formatDate(data ?? null)} ${hora.slice(0, 5)}`.trim();
}

/** Lembretes da régua de cobrança (US-FIN-071): o que saiu, o que não saiu e por quê. */
export default function LembretesPainel({ aberto, onFechar, lembretes }: { aberto: boolean; onFechar: () => void; lembretes?: Lembretes }) {
  const regua = lembretes?.regua;
  return (
    <Sheet open={aberto} onOpenChange={(v) => !v && onFechar()}>
      <SheetContent side="right" className="w-full sm:max-w-lg overflow-y-auto" data-contract="lembretes-painel">
        <SheetHeader>
          <SheetTitle>Lembretes de cobrança</SheetTitle>
          <SheetDescription>
            {!regua
              ? 'Carregando…'
              : regua.ativo
                ? `Régua ligada: ${regua.whatsapp ? 'e-mail e WhatsApp' : 'e-mail'} ${[...regua.dias_antes.map((d) => `D-${d}`), ...regua.dias.map((d) => `D+${d}`)].join(', ')}.`
                : 'Régua desligada: nenhum lembrete sai até ligar.'}{' '}
            {regua && (
              <a href="/business/settings" className="underline">Configurar</a>
            )}
          </SheetDescription>
        </SheetHeader>
        <div className="px-4 pb-4">
          {lembretes && lembretes.itens.length === 0 && (
            <p className="text-sm text-muted-foreground py-6 text-center">Nenhum lembrete registrado.</p>
          )}
          <ul className="divide-y">
            {lembretes?.itens.map((l) => (
              <li key={l.id} className="py-3 text-sm" data-contract="lembrete">
                <Inline align="baseline" justify="between">
                  <span className="font-medium">{l.cliente ?? '(sem cliente)'}</span>
                  <span className="text-xs text-muted-foreground whitespace-nowrap">{formatDateTime(l.quando)}</span>
                </Inline>
                <div className="text-xs text-muted-foreground">
                  Título <span className="font-mono">{l.numero}</span> · {l.fase === 'antes' ? 'vence' : 'venceu'} {formatDate(l.vencimento)} · D{l.fase === 'antes' ? '-' : '+'}{l.etapa_dias} · {l.canal === 'email' ? 'e-mail' : l.canal}
                </div>
                <div className="text-xs mt-1">
                  {l.status === 'enviado'
                    ? <span className="text-success-fg">Enviado</span>
                    : <span className="text-warning-fg">Não enviado: {MOTIVOS[l.motivo ?? ''] ?? l.motivo ?? '—'}</span>}
                  {l.tarefa && <span className="text-muted-foreground"> · tarefa criada para o vendedor</span>}
                </div>
              </li>
            ))}
          </ul>
          {lembretes && lembretes.itens.length >= 100 && (
            <p className="text-xs text-muted-foreground pt-2">Mostrando os 100 mais recentes.</p>
          )}
        </div>
      </SheetContent>
    </Sheet>
  );
}

