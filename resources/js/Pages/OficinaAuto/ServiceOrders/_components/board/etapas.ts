// Transições que o Pátio oferece, no arraste e no botão do cartão. Espelha o processo
// oficina_mecanica_os do OficinaAutoFsmSeeder: quem decide é o servidor (ExecuteStageActionService
// + StageGateEvaluator); aqui só se sabe qual ação pedir. Volta de etapa não é oferecida.

export interface AllowedMove {
  toColumn: string;
  actionKey: string;
  actionLabel: string;
  isCritical: boolean;
  title: string;
  description: string;
}

export const STAGE_TRANSITIONS: Record<string, AllowedMove[]> = {
  recepcao: [{
    toColumn: 'em_diagnostico', actionKey: 'iniciar_diagnostico', actionLabel: 'Iniciar diagnóstico', isCritical: false,
    title: 'Iniciar diagnóstico?', description: 'O veículo entra em diagnóstico técnico.',
  }],
  em_diagnostico: [{
    toColumn: 'aguardando_aprovacao', actionKey: 'enviar_orcamento', actionLabel: 'Enviar orçamento', isCritical: false,
    title: 'Enviar orçamento pra aprovação?', description: 'A OS vai aguardar o OK do cliente sobre o orçamento.',
  }],
  aguardando_aprovacao: [
    {
      toColumn: 'aguardando_pecas', actionKey: 'aprovar_pedir_pecas', actionLabel: 'Aprovar e pedir peças', isCritical: true,
      title: 'Cliente aprovou o orçamento?', description: 'Registra aprovação e move pra aguardar a chegada das peças.',
    },
    {
      toColumn: 'em_execucao', actionKey: 'aprovar_executar', actionLabel: 'Aprovar e executar', isCritical: true,
      title: 'Cliente aprovou — já executar?', description: 'Aprova o orçamento e inicia a execução (peças em estoque).',
    },
  ],
  aguardando_pecas: [{
    toColumn: 'em_execucao', actionKey: 'pecas_chegaram', actionLabel: 'Peças chegaram', isCritical: false,
    title: 'Peças chegaram?', description: 'Confirma a chegada das peças e inicia a execução do serviço.',
  }],
  em_execucao: [{
    toColumn: 'pronto_retirada', actionKey: 'concluir_servico', actionLabel: 'Concluir serviço', isCritical: true,
    title: 'Concluir o serviço?', description: 'Marca a OS como pronta pro cliente retirar.',
  }],
  // Entregue é etapa final e não tem coluna: só o botão chega lá, nunca o arraste.
  pronto_retirada: [{
    toColumn: 'entregue', actionKey: 'entregar', actionLabel: 'Entregar ao cliente', isCritical: false,
    title: 'Entregar ao cliente?', description: 'Marca a OS como entregue (etapa final) — sai do quadro.',
  }],
};

export const movePara = (from: string, to: string): AllowedMove | undefined =>
  STAGE_TRANSITIONS[from]?.find((m) => m.toColumn === to);

/** Rótulo do botão por etapa. Aprovação tem duas saídas, então o botão abre a OS. */
export const ROTULO_DA_ACAO: Record<string, string> = {
  recepcao: 'Iniciar diagnóstico',
  em_diagnostico: 'Enviar orçamento',
  aguardando_aprovacao: 'Ver aprovação',
  aguardando_pecas: 'Peças chegaram',
  em_execucao: 'Concluir serviço',
  pronto_retirada: 'Entregar',
};

/** Ação do botão: a única saída da etapa, ou null quando a pessoa precisa escolher na gaveta. */
export const moveDoBotao = (stageKey: string): AllowedMove | null => {
  const saidas = STAGE_TRANSITIONS[stageKey] ?? [];
  return saidas.length === 1 ? (saidas[0] ?? null) : null;
};
