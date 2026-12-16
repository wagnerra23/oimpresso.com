// Cartão do motor dentro de um título a receber, para telas de fora do motor (a Visão
// Unificada do financeiro). Busca GET /forja/motor/titulo/{id}/cartao e mostra, compacto:
//  - a proposta pendente, com a mensagem exata, e as ações de sempre (aprovar com o texto
//    visto, editar o texto, parquear, recusar com motivo), pelo mesmo POST /forja/motor/{id}/decidir;
//  - a tarefa já decidida, com o estado (esperando o cliente, resolvido, parado...);
//  (as duas pelo DecisaoDoCartao, o mesmo das telas do trabalho: venda, orçamento, OS)
//  - "O motor não cobra este título" quando a conferência segura a cobrança, com link para ela.
// Quem não é dono recebe 403 e o cartão some. Não há lógica de envio aqui: aprovar manda o hash do
// que a pessoa viu, e o servidor recusa se a mensagem mudou no caminho.

import { Link } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import DecisaoDoCartao from './DecisaoDoCartao';
import { brl, type Cartao, type MotivoRecusa } from './tipos';

type MotivoSuspeito = { motivo: string; rotulo: string; explicacao: string };

export type CartaoDoTitulo = {
  titulo_id: number;
  situacao: 'cartao' | 'suspeito' | 'vazio';
  cartao: Cartao | null;
  outros_titulos: number;
  suspeito: { motivos: MotivoSuspeito[]; href: string } | null;
  envio_ligado: boolean;
  motivos_recusa: MotivoRecusa[];
};

async function buscarCartao(tituloId: number, sinal: AbortSignal): Promise<CartaoDoTitulo | null> {
  const r = await fetch(`/forja/motor/titulo/${tituloId}/cartao`, {
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    signal: sinal,
  });
  // 403 (não é dono), 404 (título de outra empresa) ou sessão vencida: o cartão some.
  if (!r.ok) return null;
  return (await r.json().catch(() => null)) as CartaoDoTitulo | null;
}

const juntar = (itens: string[]) =>
  itens.length <= 1 ? (itens[0] ?? '') : `${itens.slice(0, -1).join(', ')} e ${itens[itens.length - 1]}`;

export default function CartaoNoTitulo({ tituloId }: { tituloId: number }) {
  const [dados, setDados] = useState<CartaoDoTitulo | null>(null);
  const [versao, setVersao] = useState(0);
  const recarregar = useCallback(() => setVersao((v) => v + 1), []);

  // Outro título: some o cartão anterior na hora. Releitura do mesmo título: troca sem piscar.
  useEffect(() => setDados(null), [tituloId]);

  useEffect(() => {
    const ctrl = new AbortController();
    buscarCartao(tituloId, ctrl.signal)
      .then((d) => setDados(d))
      .catch((e: unknown) => {
        if (!(e instanceof DOMException && e.name === 'AbortError')) setDados(null);
      });
    return () => ctrl.abort();
  }, [tituloId, versao]);

  if (!dados || dados.situacao === 'vazio') return null;

  if (dados.situacao === 'suspeito' && dados.suspeito) {
    const motivos = dados.suspeito.motivos;
    return (
      <div
        data-contract="cartao-no-titulo"
        data-situacao="suspeito"
        className="rounded-md px-3 py-2.5 ring-1 ring-inset ring-warning/30 bg-warning/10 space-y-1.5"
      >
        <p className="text-[13px] font-semibold text-foreground">
          O motor não cobra este título: {juntar(motivos.map((m) => m.rotulo.toLowerCase()))}.
        </p>
        <ul className="space-y-1 text-[11.5px] text-muted-foreground">
          {motivos.map((m) => (
            <li key={m.motivo}>{m.explicacao}</li>
          ))}
        </ul>
        <Link href={dados.suspeito.href} className="inline-block text-[12px] font-medium text-primary underline-offset-2 hover:underline">
          Abrir a conferência das cobranças
        </Link>
      </div>
    );
  }

  const c = dados.cartao;
  if (!c) return null;
  const outros = dados.outros_titulos;
  return (
    <DecisaoDoCartao
      key={`${c.id}-${c.status}-${c.mensagem?.hash ?? ''}`}
      c={c}
      envioLigado={dados.envio_ligado}
      motivos={dados.motivos_recusa}
      onDecidido={recarregar}
      contrato="cartao-no-titulo"
      testId={`motor-titulo-cartao-${c.id}`}
      nota={
        outros > 0 && (
          <p className="text-[11.5px] text-muted-foreground">
            Esta cobrança inclui mais {outros} {outros === 1 ? 'título' : 'títulos'} do mesmo cliente, {brl(c.rs_em_jogo)} no total. A
            decisão vale para a cobrança inteira.
          </p>
        )
      }
    />
  );
}
