// /forja/motor/celular — as decisões do dia na palma da mão (motor fase 4).
//
// O dono recebe o aviso "Você tem N cobranças para aprovar hoje" com um link assinado de 12 h.
// O link abre só esta tela, sem o login do sistema e sem o menu: cartões grandes, uma coluna,
// cabe em 375 px. Cada cartão mostra a mensagem exata; Aprovar vale para o texto visto (hash),
// como no computador. "Aprovar todas" usa o mesmo lote, item por item, só com as mensagens
// prontas: ações sem mensagem ficam para aprovar uma a uma.
//
// A mensagem só sai para o cliente com o envio da empresa ligado, em horário comercial, pelas
// mesmas travas da tela do computador. Aprovar aqui grava o recibo com a origem "celular".
//
// Onda B: o que acabou de ser aprovado (um cartão ou o lote) fica no topo com o botão Desfazer e
// o tempo que falta. Desfazer devolve o cartão para decidir aqui mesmo.

import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import CartaoCelular from './_components/CartaoCelular';
import DesfazerNoCelular from './_components/DesfazerNoCelular';
import { brl, type Cartao, type ItemDoLote, type JanelaDeDesfazer, type MotivoRecusa } from './_components/tipos';

type Props = {
  cartoes: Cartao[];
  total: number;
  envioLigado: boolean;
  motivosRecusa: MotivoRecusa[];
  // Aprovações ainda na janela de desfazer (um grupo por cartão ou por lote).
  desfazer: JanelaDeDesfazer[];
};

type Compartilhado = {
  errors?: Record<string, string>;
  flash?: { success?: string | null; error?: string | null };
};

export default function MotorCelular({ cartoes, total, envioLigado, motivosRecusa, desfazer }: Props) {
  const { errors, flash } = usePage().props as Compartilhado;

  // O texto de cada mensagem na tela: começa no do sistema; o dono pode editar.
  const [textos, setTextos] = useState<Record<number, string>>({});
  const textoDe = (c: Cartao) => textos[c.id] ?? c.mensagem?.texto ?? '';
  const mudarTexto = (id: number, texto: string) => setTextos((t) => ({ ...t, [id]: texto }));

  const prontas = cartoes.filter((c) => c.mensagem?.status === 'pronto' && !!c.mensagem.texto && !!c.mensagem.hash);
  const somaProntas = prontas.reduce((s, c) => s + c.rs_em_jogo, 0);
  const [confirmando, setConfirmando] = useState(false);
  const [aprovando, setAprovando] = useState(false);

  const aprovarTodas = () => {
    if (!confirmando) {
      setConfirmando(true);
      return;
    }
    const itens: ItemDoLote[] = prontas.map((c) => {
      const texto = textoDe(c);
      const editada = texto.trim() !== (c.mensagem?.texto ?? '').trim();
      return { tarefa: c.id, preparado_hash: c.mensagem!.hash!, mensagem: editada ? texto : null };
    });
    setAprovando(true);
    router.post(
      '/forja/motor/celular/lote',
      { itens },
      {
        preserveScroll: true,
        onSuccess: () => setTextos({}),
        onFinish: () => {
          setAprovando(false);
          setConfirmando(false);
        },
      },
    );
  };

  return (
    <main className="mx-auto min-h-screen w-full max-w-md space-y-4 bg-background px-3 pb-32 pt-4 text-foreground">
      <Head title="Decisões do dia" />

      <header data-contract="cabecalho-celular" className="space-y-1">
        <h1 className="text-xl font-semibold">Decisões do dia</h1>
        <p className="text-base text-muted-foreground">
          {total === 0
            ? 'Nada esperando por você agora.'
            : total === 1
              ? '1 decisão esperando por você.'
              : `${total} decisões esperando por você.`}
        </p>
        {total > cartoes.length && (
          <p className="text-sm text-muted-foreground">
            Aqui estão as {cartoes.length} de maior resultado. As outras estão na tela Decisões do dia, no computador.
          </p>
        )}
      </header>

      {flash?.success && (
        <p role="status" data-contract="aviso-resultado" className="rounded-lg bg-muted p-3 text-base">
          {flash.success}
        </p>
      )}
      {flash?.error && (
        <p role="alert" className="rounded-lg bg-muted p-3 text-base text-destructive">
          {flash.error}
        </p>
      )}
      {errors?.lote && (
        <p role="alert" className="whitespace-pre-line rounded-lg bg-muted p-3 text-sm text-destructive">
          {errors.lote}
        </p>
      )}

      <DesfazerNoCelular janelas={desfazer ?? []} />

      {!envioLigado && cartoes.length > 0 && (
        <p data-contract="aviso-envio" className="text-sm text-muted-foreground">
          O envio ao cliente está desligado na sua empresa: aprovar registra a sua decisão e nada vai para o cliente.
        </p>
      )}

      <section data-contract="cartoes-celular" className="space-y-4">
        {cartoes.length === 0 ? (
          <p className="rounded-lg border border-border p-6 text-center text-base text-muted-foreground">
            Tudo decidido por hoje. Quando o motor tiver algo novo, você recebe outro aviso.
          </p>
        ) : (
          cartoes.map((c) => (
            <CartaoCelular
              key={c.id}
              c={c}
              envioLigado={envioLigado}
              motivos={motivosRecusa ?? []}
              texto={textoDe(c)}
              onTexto={mudarTexto}
            />
          ))
        )}
      </section>

      {prontas.length > 1 && (
        <div
          data-contract="aprovar-todas"
          className="fixed inset-x-0 bottom-0 border-t border-border bg-background px-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] pt-3"
        >
          <div className="mx-auto max-w-md space-y-2">
            {confirmando && (
              <p className="text-sm">
                Cada mensagem vai do jeito que está no cartão, somando {brl(somaProntas)} em jogo.
              </p>
            )}
            <div className={confirmando ? 'grid grid-cols-2 gap-2' : 'grid grid-cols-1'}>
              {confirmando && (
                <Button variant="ghost" className="h-14 text-base" onClick={() => setConfirmando(false)}>
                  Voltar
                </Button>
              )}
              <Button className="h-14 w-full text-base" disabled={aprovando} onClick={aprovarTodas}>
                {confirmando ? `Confirmar as ${prontas.length}` : `Aprovar as ${prontas.length} mensagens`}
              </Button>
            </div>
          </div>
        </div>
      )}
    </main>
  );
}
