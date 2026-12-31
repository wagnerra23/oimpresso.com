// JanaSugere.tsx — quadro "Jana sugere" da gaveta da NF-e (UC-FNFE-95).
// Forma do `SefazActionCard` do protótipo (prototipo-ui/cowork/Wagner/fiscal-page.jsx): título, passos
// numerados e botões. O texto vem de `_lib/jana-sugere.ts`, pela tabela oficial de códigos da SEFAZ.
//
// Só aparecem botões que fazem alguma coisa. Até 2026-12-18 todos ficavam desligados com "Ação em PR
// seguinte", e havia um "Marcar como bloqueada" que não existe no sistema.

import { Bot } from 'lucide-react';

import AcaoDaRecusa from '@/Components/NfeBrasil/AcaoDaRecusa';
import { Button, buttonVariants } from '@/Components/ui/button';
import { linkWhatsApp, numeroWhatsApp } from '@/Lib/whatsapp';

import { btnProps } from '../_lib/botao-fiscal';
import {
  ASSUNTO_AVISO_CLIENTE,
  DENEGACAO,
  DESTINO,
  itemDoMotivo,
  linkEmail,
  mensagemAoCliente,
  sugestaoSefaz,
} from '../_lib/jana-sugere';
import type { DetalheEstado } from '../_lib/nota-detalhe';

interface JanaSugereProps {
  cstat: number;
  motivo: string | null;
  /** 55 (NF-e) ou 65 (NFC-e). */
  modelo: number;
  transactionId: number | null;
  detalhe: DetalheEstado;
  onRetransmitir: () => void;
  ocupado: boolean;
  /** "1234, série 1": vai no aviso à equipe. */
  numero?: string;
}

export default function JanaSugere({ cstat, motivo, modelo, transactionId, detalhe, onRetransmitir, ocupado, numero }: JanaSugereProps) {
  // Código fora da lista: a pessoa não fica sem saída, avisa a equipe com um toque.
  const sugestao = sugestaoSefaz(cstat, motivo, modelo) ?? {
    titulo: motivo?.trim() || 'A SEFAZ recusou a nota',
    passos: ['Leia o motivo. Se não souber o que corrigir, toque em Avisar a equipe: a resposta chega em Meus chamados.'],
    acoes: ['avisar-equipe' as const],
  };

  const dados = detalhe.fase === 'pronto' ? detalhe.dados : null;
  const cliente = dados?.cliente ?? null;

  // O item que a SEFAZ apontou ([nItem:N]); sem ele, o único item da nota. Sem produto, a venda.
  const n = itemDoMotivo(motivo);
  const itens = dados?.itens ?? [];
  const item = n !== null ? itens[n - 1] : itens.length === 1 ? itens[0] : undefined;

  const aviso = mensagemAoCliente(cliente?.nome ?? '', motivo);
  const temWhats = numeroWhatsApp(cliente?.telefone) !== null;

  const avisoDaEquipe = { label: 'Avisar a equipe', url: null, avisar: `A nota ${numero ?? ''} foi recusada pela SEFAZ: ${cstat} ${motivo ?? ''}`.slice(0, 1000) };

  const botoes = sugestao.acoes.flatMap((acao) => {
    switch (acao) {
      case 'retransmitir':
        // Sem venda ligada o servidor recusa a retransmissão (`NfeService::retransmitirInterno`, passo 4).
        if (!transactionId) return [];
        return [
          <Button key={acao} type="button" {...btnProps('ghost')} onClick={onRetransmitir} disabled={ocupado}>
            Retransmitir
          </Button>,
        ];
      case 'abrir-venda':
        // `?open=` abre a venda na lista e `aba=fiscal`, direto na aba Fiscal, onde ficam "Emitir NFC-e" e "Emitir NF-e".
        return transactionId
          ? [<Button key={acao} asChild {...btnProps('primary')}><a href={`/sells?open=${transactionId}&aba=fiscal`}>Abrir a venda</a></Button>]
          : [];
      case 'abrir-produto':
        if (item?.produtoId) {
          return [
            <Button key={acao} asChild {...btnProps('primary')}>
              <a href={`/products/${item.produtoId}/edit`}>Abrir o produto {item.nome}</a>
            </Button>,
          ];
        }
        return transactionId
          ? [<Button key={acao} asChild {...btnProps('primary')}><a href={`/sells/${transactionId}`}>Abrir a venda</a></Button>]
          : [];
      case 'abrir-cliente':
        return cliente
          ? [<Button key={acao} asChild {...btnProps('ghost')}><a href={`/contacts/${cliente.id}`}>Abrir cadastro do cliente</a></Button>]
          : [];
      case 'avisar-cliente': {
        if (!cliente) return [];
        const links = [];
        if (temWhats) {
          links.push(
            <Button key="whats" asChild {...btnProps('primary')}>
              <a href={linkWhatsApp(cliente.telefone, aviso)} target="_blank" rel="noopener noreferrer">Avisar por WhatsApp</a>
            </Button>,
          );
        }
        if (cliente.email) {
          links.push(
            <Button key="email" asChild {...btnProps(temWhats ? 'ghost' : 'primary')}>
              <a href={linkEmail(cliente.email, ASSUNTO_AVISO_CLIENTE, aviso)}>Avisar por e-mail</a>
            </Button>,
          );
        }
        return links;
      }
      case 'avisar-equipe':
        return [<AcaoDaRecusa key={acao} className={buttonVariants({ variant: 'cowork-primary' })} acao={avisoDaEquipe} />];
      default: {
        const d = DESTINO[acao];
        return d ? [<Button key={acao} asChild {...btnProps('primary')}><a href={d.url}>{d.label}</a></Button>] : [];
      }
    }
  });

  // Aviso ao cliente sugerido, mas sem celular nem e-mail liberado no cadastro: diz por quê.
  const semCanal = sugestao.acoes.includes('avisar-cliente') && cliente !== null && !temWhats && !cliente.email;

  const passos = [...sugestao.passos, ...(transactionId ? sugestao.passosComVenda ?? [] : [])];
  const semVenda = sugestao.acoes.includes('retransmitir') && !transactionId;

  return (
    <div className="fx-action-card" data-contract="jana-sugere">
      <div className="fx-action-h">
        <span className="fx-action-spark">
          <Bot size={14} aria-hidden="true" />
        </span>
        <div>
          <b>Jana sugere · SEFAZ {cstat}</b>
          <small>{sugestao.titulo}</small>
        </div>
      </div>
      <ol className="fx-action-steps">
        {passos.map((s, i) => (
          <li key={i}>
            <span className="fx-action-n">{i + 1}</span>
            <span>{s}</span>
          </li>
        ))}
      </ol>
      {botoes.length > 0 && <div className="fx-action-btns">{botoes}</div>}
      {semCanal && (
        <p className="fx-drawer-hint">O cliente não tem celular nem e-mail liberado para aviso no cadastro.</p>
      )}
      {semVenda && (
        <p className="fx-drawer-hint">Esta nota não está ligada a uma venda, por isso não dá para retransmitir por aqui. Corrija e emita de novo pela tela em que ela foi feita.</p>
      )}
      {/* Denegada: a pendência é no cadastro da SEFAZ, e a nossa equipe não tem o que corrigir. */}
      {!DENEGACAO.includes(cstat) && !sugestao.acoes.includes('avisar-equipe') && (
        <p className="fx-drawer-hint">Fez isso e não resolveu? <AcaoDaRecusa acao={avisoDaEquipe} /></p>
      )}
      <small className="fx-action-foot">fonte: tabela de códigos da SEFAZ</small>
    </div>
  );
}
