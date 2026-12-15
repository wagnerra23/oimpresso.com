// UC-PIDX-58: os avisos "a conferir" do produto no painel (aba Dados), gravados pela migração do
// Delphi, um por motivo. A pessoa confere e marca; ninguém corrige sozinho. Os conferidos ficam como
// histórico, com quem conferiu e quando. Decisão: memory/decisions/proposals/
// 2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md.

import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Inline } from '@/Components/layout';
import { dataBr, type ConferenciaDoProduto } from './tipos';

interface Props {
  produtoId: number;
  conferencias: ConferenciaDoProduto[];
  /** `product.update`: só quem edita o produto marca como conferido. */
  podeConferir: boolean;
  /** Classe do botão pequeno do painel. */
  classeBotao?: string;
}

export default function AvisosAConferir({ produtoId, conferencias, podeConferir, classeBotao = '' }: Props) {
  const [enviando, setEnviando] = useState<number | null>(null);
  if (conferencias.length === 0) return null;
  const abertos = conferencias.filter((c) => c.conferido_em === null);
  const conferidos = conferencias.filter((c) => c.conferido_em !== null);

  const conferir = (id: number) => {
    setEnviando(id);
    router.post(`/products/${produtoId}/conferencias/${id}/conferir`, {}, {
      preserveScroll: true,
      preserveState: true,
      only: ['detalhe', 'lista'],
      onFinish: () => setEnviando(null),
    });
  };

  return (
    <div className="pb-natureza" style={{ gridColumn: '1 / -1' }} data-contract="produto-detalhe-a-conferir">
      <span className="pb-natureza-l">{abertos.length > 0 ? `A conferir (${abertos.length})` : 'Conferido'}</span>
      {abertos.map((c) => (
        <Inline key={c.id} gap={3} justify="between" data-contract="produto-aviso-aberto">
          <div className="min-w-0">
            <b className="text-[var(--warn)]">{c.rotulo}</b>
            {c.detalhe && <div className="pb-help">{c.detalhe}</div>}
          </div>
          {podeConferir && (
            <Button
              type="button"
              variant="outline"
              size="sm"
              className={classeBotao}
              disabled={enviando !== null}
              onClick={() => conferir(c.id)}
            >
              Marcar como conferido
            </Button>
          )}
        </Inline>
      ))}
      {conferidos.map((c) => (
        <div key={c.id} className="pb-help" data-contract="produto-aviso-conferido">
          {c.rotulo} · conferido{c.conferido_por ? ` por ${c.conferido_por}` : ''} em {dataBr(c.conferido_em)}
        </div>
      ))}
    </div>
  );
}
