// A conta da troca de plano, vista antes do pedido. Todo valor chega pronto do servidor.
import { useEffect, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';

interface Conta {
  plano_atual: string; plano_novo: string; dias: number; credito: string; preco: string; pagar: string;
  dias_a_mais: number; acima: string[]; perde: string[];
}

async function pedir<T>(url: string, method: 'GET' | 'POST'): Promise<{ ok: boolean; corpo: T & { message?: string } }> {
  const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
  const r = await fetch(url, { method, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token } });
  return { ok: r.ok, corpo: await r.json().catch(() => ({})) };
}

export function TrocaDePlano({ pacote, onFechar }: { pacote: { id: number; nome: string }; onFechar: () => void }) {
  const url = `/subscription/${pacote.id}/troca`;
  const [conta, setConta] = useState<Conta | null>(null);
  const [erro, setErro] = useState('');
  const [feito, setFeito] = useState('');
  const [enviando, setEnviando] = useState(false);

  useEffect(() => {
    let vale = true;
    pedir<Conta>(url, 'GET')
      .then((r) => { if (vale) { if (r.ok) setConta(r.corpo); else setErro(r.corpo.message ?? 'Não consegui fazer a conta agora.'); } })
      .catch(() => { if (vale) setErro('Sem conexão. Tente de novo.'); });
    return () => { vale = false; };
  }, [url]);

  const confirmar = async () => {
    setEnviando(true);
    setErro('');
    try {
      const r = await pedir<{ msg?: string }>(url, 'POST');
      if (r.ok) setFeito(r.corpo.msg ?? 'Pedido registrado.');
      else setErro(r.corpo.message ?? 'Não consegui registrar o pedido.');
    } catch {
      setErro('Sem conexão. Tente de novo.');
    }
    setEnviando(false);
  };

  return (
    <Sheet open onOpenChange={(a) => !a && onFechar()}>
      <SheetContent className="w-full sm:max-w-md" data-contract="superadmin.minha-assinatura.troca">
        <SheetHeader>
          <SheetTitle>Trocar para {pacote.nome}</SheetTitle>
          <SheetDescription>O plano atual vale até o pagamento ser confirmado.</SheetDescription>
        </SheetHeader>
        <div className="flex flex-col gap-4 px-4 text-sm">
          {!conta && !erro && <Skeleton className="h-32 w-full" />}
          {conta && (
            <>
              <dl className="flex flex-col gap-2 tabular-nums">
                <div className="flex justify-between gap-3"><dt>{conta.plano_novo}</dt><dd>{conta.preco}</dd></div>
                <div className="flex justify-between gap-3"><dt>Sobra do plano atual ({conta.dias === 1 ? '1 dia' : `${conta.dias} dias`})</dt><dd>− {conta.credito}</dd></div>
                <div className="flex justify-between gap-3 border-t pt-2 font-medium"><dt>A pagar</dt><dd>{conta.pagar}</dd></div>
              </dl>
              {conta.dias_a_mais > 0 && <p>A sobra é maior que o preço: você ganha {conta.dias_a_mais === 1 ? '1 dia' : `${conta.dias_a_mais} dias`} a mais no plano novo.</p>}
              {conta.acima.length > 0 && <Lista titulo="Já passa do limite do plano novo" itens={conta.acima} rodape="Nada é apagado, mas você não cadastra mais até ficar dentro do limite." />}
              {conta.perde.length > 0 && <Lista titulo="Deixa de ter" itens={conta.perde} />}
            </>
          )}
          {erro && <p role="alert" className="text-destructive">{erro}</p>}
          {feito && <p role="status">{feito}</p>}
        </div>
        <SheetFooter>
          {conta && !feito && <Button onClick={confirmar} disabled={enviando}>Pedir a troca</Button>}
          <Button variant="outline" onClick={() => (feito ? window.location.reload() : onFechar())}>{feito ? 'Fechar' : 'Agora não'}</Button>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}

function Lista({ titulo, itens, rodape }: { titulo: string; itens: string[]; rodape?: string }) {
  return (
    <div className="rounded-md border p-3">
      <p className="font-medium">{titulo}</p>
      <ul className="mt-1 list-disc pl-4 text-muted-foreground">{itens.map((i) => <li key={i}>{i}</li>)}</ul>
      {rodape && <p className="mt-2 text-xs text-muted-foreground">{rodape}</p>}
    </div>
  );
}
