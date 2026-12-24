// useAcao — ação de um botão (POST) com o que as telas da Associação deixavam de fora:
// a recusa do servidor aparece (`erro`, para mostrar em `ErroDaAcao`; o toast global só lê
// `flash.error`) e o botão trava enquanto o pedido corre (`ocupado`), para o clique duplo não
// concluir duas etapas nem abrir dois processos.
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { primeiroErro } from './ConfirmarAcao';

export function useAcao() {
  const [erro, setErro] = useState<string | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const enviar = (url: string, dados: Parameters<typeof router.post>[1] = {}, onSuccess?: () => void, opcoes: { preserveState?: boolean; only?: string[] } = {}) => {
    if (ocupado) return;
    setErro(null);
    setOcupado(true);
    router.post(url, dados, {
      preserveScroll: true,
      ...opcoes,
      onSuccess: () => onSuccess?.(),
      onError: (e) => setErro(primeiroErro(e)),
      onFinish: () => setOcupado(false),
    });
  };
  return { erro, fecharErro: () => setErro(null), ocupado, enviar };
}
