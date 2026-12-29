// A decisão do dono sobre um cartão proposto: o texto (que ele pode editar), o que dá para aprovar e o
// envio. Uma lógica só para a lista do motor (CartaoProposta) e para a conversa da Jana. Aprovar manda o
// hash do que ele viu: se a mensagem mudou no caminho, o servidor recusa e pede para conferir.

import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ACAO_RECADO, type Cartao } from './tipos';

// `aoAprovar`: avisa quem mostra o cartão que o sim passou no servidor (a conversa da Jana diz o que aprendeu).
export function useDecisao(c: Cartao, envioLigado: boolean, aoAprovar?: (editada: boolean) => void) {
  const props = usePage().props as { errors?: Record<string, string>; memoria?: { ja_falei_dias?: number } };
  const erros = props.errors ?? {};

  const m = c.mensagem;
  const recado = c.acao === ACAO_RECADO;
  // Recado a pessoa (o pedido na conversa ou o que nasce de uma fonte): vale a chave do tipo da pessoa.
  const aPessoa = recado || !!m?.para;
  const escolhendo = m?.status === 'escolher_destinatario';
  const pronta = m?.status === 'pronto' && !!m.texto && !!m.hash;
  const rascunho = m?.status === 'rascunho' && !!m.texto && !!m.hash;
  const [texto, setTexto] = useState(m?.texto ?? '');
  const editada = pronta && texto.trim() !== (m?.texto ?? '').trim();
  const [enviando, setEnviando] = useState(false);

  // Recado: vale a chave do tipo da pessoa; cobrança: a chave do envio ao cliente.
  const ligado = aPessoa ? m?.envio_ligado === true : envioLigado;

  const decidir = (decisao: 'aprovar' | 'parquear' | 'recusar', motivoTipo: string | null = null, nota = '') => {
    setEnviando(true);
    router.post(
      `/forja/motor/${c.id}/decidir`,
      {
        decisao,
        motivo: decisao === 'recusar' && nota.trim() !== '' ? nota : null,
        motivo_tipo: decisao === 'recusar' ? motivoTipo : null,
        preparado_hash: decisao === 'aprovar' && (pronta || rascunho) ? m!.hash : null,
        mensagem: decisao === 'aprovar' && editada ? texto : null,
      },
      {
        preserveScroll: true,
        onSuccess: () => {
          if (decisao === 'aprovar') aoAprovar?.(editada);
        },
        onFinish: () => setEnviando(false),
      },
    );
  };

  return {
    m,
    recado,
    aPessoa,
    escolhendo,
    pronta,
    rascunho,
    texto,
    setTexto,
    editada,
    enviando,
    ligado,
    vaiSair: pronta && m!.na_lista === true && ligado,
    podeAprovar: !enviando && !escolhendo && !(pronta && texto.trim() === ''),
    erro: erros.tarefa === String(c.id) ? (erros.decisao ?? null) : null,
    // Por quantos dias o "já falei" segura (memória do gerente, onda C).
    diasJaFalei: props.memoria?.ja_falei_dias ?? 7,
    decidir,
  };
}
