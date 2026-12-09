// US-FIN-089 — boleto pago que não teve título aberto para baixar.
// O dinheiro entrou no banco e nada foi baixado: o financeiro decide o destino.
// Só leitura. Não renderiza nada quando não há pendência.

import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { AlertCircle } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { brl, fmtDate } from '../_lib/cobranca-shared';

export interface PagamentoSemDestinoItem {
  id: number;
  cobranca_id: number;
  titulo_id: number | null;
  titulo_numero: string | null;
  titulo_href: string | null;
  cliente: string | null;
  motivo: 'titulo_quitado' | 'titulo_cancelado' | 'titulo_nao_encontrado' | 'sem_conta' | string;
  valor_pago: number;
  paga_em: string;
}

export interface PagamentosSemDestinoProps {
  qtd: number;
  total: number;
  itens: PagamentoSemDestinoItem[];
}

const MOTIVO: Record<string, string> = {
  titulo_quitado: 'Título já quitado',
  titulo_cancelado: 'Título cancelado',
  titulo_nao_encontrado: 'Título não encontrado',
  sem_conta: 'Sem conta bancária',
};

export default function PagamentosSemDestino({ dados }: { dados?: PagamentosSemDestinoProps | null }) {
  const [aberto, setAberto] = useState(false);
  if (!dados || dados.qtd === 0) return null;

  return (
    <Alert data-contract="cob-sem-destino">
      <AlertCircle />
      <AlertTitle>
        {dados.qtd === 1 ? '1 boleto pago que não baixou nenhum título' : `${dados.qtd} boletos pagos que não baixaram nenhum título`}
        {' · '}
        <span className="tabular-nums">{brl(dados.total)}</span>
      </AlertTitle>
      <AlertDescription>
        <p>O dinheiro entrou no banco e não baixou nenhum título. Decida: devolver ao cliente, usar como crédito ou baixar em outro título.</p>
        <button type="button" className="underline underline-offset-2" onClick={() => setAberto(v => !v)} aria-expanded={aberto}>
          {aberto ? 'Esconder' : 'Ver pagamentos'}
        </button>
        {aberto && (
          <table className="mt-2 w-full text-[12.5px]">
            <thead>
              <tr className="text-left text-muted-foreground">
                <th className="py-1 pr-3 font-medium">Pago em</th>
                <th className="py-1 pr-3 font-medium">Cliente</th>
                <th className="py-1 pr-3 font-medium">Título</th>
                <th className="py-1 pr-3 font-medium">Motivo</th>
                <th className="py-1 text-right font-medium">Valor</th>
              </tr>
            </thead>
            <tbody>
              {dados.itens.map(i => (
                <tr key={i.id} className="border-t">
                  <td className="py-1 pr-3">{fmtDate(i.paga_em)}</td>
                  <td className="py-1 pr-3">{i.cliente ?? '—'}</td>
                  <td className="py-1 pr-3">
                    {i.titulo_href && i.titulo_numero
                      ? <Link href={i.titulo_href} className="underline underline-offset-2">{i.titulo_numero}</Link>
                      : (i.titulo_numero ?? '—')}
                  </td>
                  <td className="py-1 pr-3">{MOTIVO[i.motivo] ?? i.motivo}</td>
                  <td className="py-1 text-right tabular-nums">{brl(i.valor_pago)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </AlertDescription>
    </Alert>
  );
}
