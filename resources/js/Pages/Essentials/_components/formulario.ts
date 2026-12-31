// Ajudas de formulário das telas do Essentials (Configurações, Tarefas, Base de conhecimento).
//
// Duas coisas que os scorecards dessas telas cobravam igual (Stripe/Linear/Notion):
//   1. aviso antes de sair com alteração não salva — o navegador (fechar aba / F5) e a
//      navegação do Inertia (clicar no menu, no Voltar, no Cancelar);
//   2. Ctrl+S / Cmd+S salva o formulário sem tirar a mão do teclado.
//
// Nenhum dado muda aqui: só decide se a navegação segue e chama o submit que a tela já tem.

import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

export const TEXTO_SAIR_SEM_SALVAR = 'Há alterações não salvas. Sair e descartar o que foi digitado?';

/**
 * Pergunta antes de sair quando `sujo` é verdadeiro. Visitas que NÃO são GET (o próprio
 * envio do formulário) passam direto. `liberar()` desarma o aviso — chame no onSuccess
 * antes de redirecionar, ou quando o usuário já confirmou o descarte.
 */
export function useAvisoAlteracoes(sujo: boolean) {
  const sujoRef = useRef(sujo);
  sujoRef.current = sujo;
  const liberadoRef = useRef(false);

  useEffect(() => {
    const aoFechar = (e: BeforeUnloadEvent) => {
      if (!sujoRef.current || liberadoRef.current) return;
      e.preventDefault();
      e.returnValue = '';
    };
    window.addEventListener('beforeunload', aoFechar);
    const remover = router.on('before', (evento) => {
      const visita = evento.detail.visit;
      if (String(visita.method).toLowerCase() !== 'get' || visita.prefetch) return;
      if (!sujoRef.current || liberadoRef.current) return;
      if (!window.confirm(TEXTO_SAIR_SEM_SALVAR)) {
        evento.preventDefault();
        return false;
      }
      liberadoRef.current = true;
    });
    return () => {
      window.removeEventListener('beforeunload', aoFechar);
      remover();
    };
  }, []);

  return {
    liberar: () => {
      liberadoRef.current = true;
    },
  };
}

/** Ctrl+S / Cmd+S chama `salvar` (o navegador não abre o "Salvar página"). */
export function useAtalhoSalvar(salvar: () => void, ativo = true) {
  const salvarRef = useRef(salvar);
  salvarRef.current = salvar;
  useEffect(() => {
    if (!ativo) return;
    const aoTeclar = (e: KeyboardEvent) => {
      if ((e.ctrlKey || e.metaKey) && !e.altKey && e.key.toLowerCase() === 's') {
        e.preventDefault();
        salvarRef.current();
      }
    };
    window.addEventListener('keydown', aoTeclar);
    return () => window.removeEventListener('keydown', aoTeclar);
  }, [ativo]);
}

/** Rótulo curto do atalho para mostrar no botão ("Ctrl+S" ou "⌘S"). */
export function rotuloAtalhoSalvar(): string {
  if (typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform)) return '⌘S';
  return 'Ctrl+S';
}
