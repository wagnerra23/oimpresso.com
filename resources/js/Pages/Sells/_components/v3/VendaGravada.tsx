// A faixa da venda que acabou de ser gravada, com o papel dela (UC-V463) e a impressão sozinha (UC-V476).
//
// Imprimir sozinho é escolha de cada computador, guardada no navegador, e nasce desligado: o caixa tem impressora, o
// vendedor da rua não.
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import { Inline } from '@/Components/layout';
import { imprimirPdf } from '@/Lib/imprimirPdf';
import { printSaleReceipt } from '@/Lib/printSaleReceipt';
import { brl } from './numeros';

export type VendaSalva = {
  id: number;
  numero: string;
  total: number;
  ordemDeEntrega: string | null;
  /** Endereço do recibo da empresa; null em orçamento. */
  recibo?: string | null;
  producao?: 'aprovada' | 'aguarda' | null;
};

const CHAVE = 'oimpresso.venda-v3.imprimir-ao-gravar';
const ULTIMA = 'oimpresso.venda-v3.ultima-impressa';

function guardado(onde: 'localStorage' | 'sessionStorage', chave: string): string | null {
  try {
    return window[onde].getItem(chave);
  } catch {
    return null; // navegador sem armazenamento: não imprime sozinho
  }
}

function guardar(onde: 'localStorage' | 'sessionStorage', chave: string, valor: string): boolean {
  try {
    window[onde].setItem(chave, valor);
    return true;
  } catch {
    return false;
  }
}

export default function VendaGravada({ venda }: { venda: VendaSalva }) {
  const [sozinho, setSozinho] = useState(() => guardado('localStorage', CHAVE) === '1');
  const [erro, setErro] = useState<string | null>(null);
  const [imprimindo, setImprimindo] = useState(false);
  const jaTentou = useRef(false);
  const temPapel = !!(venda.ordemDeEntrega || venda.recibo);

  const imprimir = async () => {
    setErro(null);
    setImprimindo(true);
    try {
      if (venda.ordemDeEntrega) await imprimirPdf(venda.ordemDeEntrega);
      else if (venda.recibo) await printSaleReceipt({ printUrl: venda.recibo, invoiceNo: venda.numero });
    } catch {
      setErro(venda.ordemDeEntrega ? 'Não deu para imprimir daqui. Abra a ordem de entrega e imprima por ela.' : 'Não deu para imprimir daqui. Abra a venda e imprima por ela.');
    } finally {
      setImprimindo(false);
    }
  };

  /* Quem gravou no celular estava no fim da página: a faixa vem para a vista (UC-V479). */
  const faixa = useRef<HTMLDivElement>(null);
  useEffect(() => {
    faixa.current?.scrollIntoView?.({ block: 'center' }); // sem devolver: em navegador novo volta uma promessa, e o React a chamaria ao sair
  }, []);

  /* Uma vez por venda: voltar no navegador traz a faixa de novo e não pode repetir o papel. */
  useEffect(() => {
    if (jaTentou.current || !sozinho || !temPapel || guardado('sessionStorage', ULTIMA) === String(venda.id)) return;
    jaTentou.current = true;
    if (guardar('sessionStorage', ULTIMA, String(venda.id))) void imprimir();
    // Só na chegada: marcar a caixa agora vale para a próxima venda.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  return (
    <Inline ref={faixa} gap={3} wrap align="center" role="status" className="mb-3 rounded-lg border border-border bg-success-soft px-4 py-3 text-[13px] leading-[1.4]">
      <span>
        Venda <b>{venda.numero}</b> gravada, {brl(venda.total)}.
        {venda.producao === 'aprovada' && ' Os itens foram para a produção.'}
        {venda.producao === 'aguarda' && ' Falta aprovar a venda para a produção começar.'}
        {erro && <span className="block text-destructive-fg">{erro}</span>}
      </span>
      <Inline gap={2} wrap align="center" className="ml-auto">
        {temPapel && (
          <>
            <span className="inline-flex items-center gap-1.5">
              <Checkbox
                id="v3-imprimir-sozinho"
                checked={sozinho}
                onCheckedChange={(c) => {
                  setSozinho(c === true);
                  guardar('localStorage', CHAVE, c === true ? '1' : '0');
                }}
              />
              <Label htmlFor="v3-imprimir-sozinho" className="cursor-pointer text-[12.5px] leading-none">Imprimir sozinho nas próximas</Label>
            </span>
            <Button size="sm" variant="outline" disabled={imprimindo} onClick={() => void imprimir()}>Imprimir</Button>
          </>
        )}
        {venda.ordemDeEntrega && (
          <Button size="sm" variant="outline" asChild>
            <a href={venda.ordemDeEntrega} target="_blank" rel="noopener noreferrer">Ordem de entrega</a>
          </Button>
        )}
        <Button size="sm" variant="outline" asChild>
          <a href={`/sells/${venda.id}`}>Abrir a venda</a>
        </Button>
      </Inline>
    </Inline>
  );
}
