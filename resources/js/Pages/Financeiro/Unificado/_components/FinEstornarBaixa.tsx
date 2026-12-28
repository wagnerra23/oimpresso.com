// FinEstornarBaixa — desfazer um recebimento ou pagamento pelo computador, com motivo e confirmação.
// A regra é do servidor (EstornoDeBaixa, a mesma do aplicativo): POST /financeiro/unificado/{id}/estornar.
// Nada é apagado: entra a linha de estorno e o lançamento volta a ficar em aberto. Nenhum valor é calculado aqui.
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Undo2 } from 'lucide-react';
import { Stack } from '@/Components/layout';
import {
  AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

interface Props {
  lancamento: { id: number; kind: 'receivable' | 'payable'; status: string; contraparte: string; valor: number; tem_baixa_ativa?: boolean };
  pode?: { receber: boolean; pagar: boolean } | null;
}

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

export function FinEstornarBaixa({ lancamento, pode }: Props) {
  const [aberto, setAberto] = useState(false);
  const [motivo, setMotivo] = useState('');
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);
  const receber = lancamento.kind === 'receivable';
  const liquidado = lancamento.status === 'recebido' || lancamento.status === 'pago';
  if (!liquidado || !lancamento.tem_baixa_ativa || !(receber ? pode?.receber : pode?.pagar)) return null;

  const fechar = () => {
    setAberto(false);
    setMotivo('');
    setErro(null);
  };
  const confirmar = () => {
    setErro(null);
    router.post(`/financeiro/unificado/${lancamento.id}/estornar`, { motivo: motivo.trim() }, {
      preserveScroll: true,
      onStart: () => setEnviando(true),
      onFinish: () => setEnviando(false),
      onSuccess: fechar,
      onError: (e) => setErro(Object.values(e)[0] ?? 'Não foi possível desfazer. Tente de novo.'),
    });
  };
  const acao = receber ? 'Desfazer recebimento' : 'Desfazer pagamento';

  return (
    <>
      <Button variant="outline" size="sm" className="fin-foot-icon-btn" title={acao} onClick={() => setAberto(true)} data-contract="fin-estornar">
        <Undo2 className="h-4 w-4" aria-hidden />
        <span className="ml-1">{acao}</span>
      </Button>
      <AlertDialog open={aberto} onOpenChange={(o) => !o && fechar()}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{acao}?</AlertDialogTitle>
            <AlertDialogDescription>
              {lancamento.contraparte} · {brl(lancamento.valor)}. O lançamento volta a ficar em aberto e o estorno fica no histórico. O dinheiro não é devolvido por aqui.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <Stack gap={1}>
            <Label htmlFor="fin-estorno-motivo">Motivo</Label>
            <Input id="fin-estorno-motivo" maxLength={200} value={motivo} onChange={(e) => setMotivo(e.target.value)} />
            {erro && (
              <p role="alert" className="text-sm text-destructive-fg">
                {erro}
              </p>
            )}
          </Stack>
          <AlertDialogFooter>
            <AlertDialogCancel>Voltar</AlertDialogCancel>
            <Button variant="destructive" disabled={enviando || motivo.trim().length < 3} onClick={confirmar}>
              {enviando ? 'Desfazendo…' : 'Desfazer'}
            </Button>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  );
}
