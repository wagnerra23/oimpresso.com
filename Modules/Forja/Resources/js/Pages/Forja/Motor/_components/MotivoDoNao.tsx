// Motivo do não (onda C): ao recusar, um toque num motivo recusa e ensina o gerente. Cada motivo
// muda o que ele propõe depois (o efeito fica no recibo da recusa). Motivo é opcional: escrever o
// porquê e tocar em "Recusar" segue como antes. Serve o cartão do computador e o do celular.

import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Textarea } from '@/Components/ui/textarea';
import { ACAO_RECADO, ACOES_DE_COBRANCA, type Cartao, type MotivoRecusa } from './tipos';

// Os chips da tela, na ordem. Os motivos antigos (bom pagador, não é a hora) seguem aceitos, sem chip.
const DA_TELA = ['ja_pagou', 'ja_falei', 'valor_errado', 'cedo_demais', 'nao_cobrar', 'outro'];
const SO_DE_COBRANCA = ['ja_pagou', 'valor_errado', 'nao_cobrar'];

function efeito(chave: string, diasJaFalei: number): string {
  switch (chave) {
    case 'ja_pagou':
      return 'Os títulos vão para a conferência e não são cobrados até alguém conferir.';
    case 'valor_errado':
      return 'Os títulos vão para a conferência do valor e não são cobrados até alguém conferir.';
    case 'ja_falei':
      return `Nada do motor para esta pessoa por ${diasJaFalei} ${diasJaFalei === 1 ? 'dia' : 'dias'}: nem cobrança, nem lembrete, nem recado.`;
    case 'cedo_demais':
      return 'Este cartão espera a próxima faixa de atraso e este tipo de cartão perde força (nunca some).';
    case 'nao_cobrar':
      return 'Vira a regra "não cobrar este cliente". Você tira quando quiser.';
    default:
      return 'Escreva o motivo: ele fica guardado.';
  }
}

type Props = {
  c: Cartao;
  motivos: MotivoRecusa[];
  enviando: boolean;
  onRecusar: (motivoTipo: string | null, nota: string) => void;
  onVoltar: () => void;
  diasJaFalei?: number;
  celular?: boolean;
};

export default function MotivoDoNao({ c, motivos, enviando, onRecusar, onVoltar, diasJaFalei = 7, celular = false }: Props) {
  const [nota, setNota] = useState('');
  const [outro, setOutro] = useState(false);
  const [dica, setDica] = useState<string | null>(null);

  const recado = c.acao === ACAO_RECADO;
  const cobranca = ACOES_DE_COBRANCA.includes(c.acao) && !!c.cliente_id;
  const temPessoa = recado || !!c.cliente_id;
  const rotulos = new Map(motivos.map((m) => [m.chave, m.rotulo]));
  const chips = DA_TELA.filter((k) => rotulos.has(k))
    .filter((k) => cobranca || !SO_DE_COBRANCA.includes(k))
    .filter((k) => k !== 'ja_falei' || temPessoa);

  const notaOk = nota.trim().length >= 3;
  const alto = celular ? 'min-h-11 text-base' : '';

  return (
    <div data-contract="motivo-do-nao" className="space-y-2">
      <p className={celular ? 'text-sm font-medium' : 'text-xs font-medium'}>Por que não? Um toque recusa.</p>
      <div className="flex flex-wrap gap-2" role="group" aria-label="Motivo da recusa">
        {chips.map((k) => (
          <Button
            key={k}
            type="button"
            size="sm"
            variant={k === 'outro' && outro ? 'secondary' : 'outline'}
            className={alto}
            disabled={enviando}
            onFocus={() => setDica(efeito(k, diasJaFalei))}
            onMouseEnter={() => setDica(efeito(k, diasJaFalei))}
            onClick={() => (k === 'outro' ? setOutro(true) : onRecusar(k, nota))}
          >
            {rotulos.get(k)}
          </Button>
        ))}
      </div>
      {dica && <p className="text-xs text-muted-foreground">{dica}</p>}
      <Textarea
        value={nota}
        onChange={(e) => setNota(e.target.value)}
        className={celular ? 'text-base' : undefined}
        placeholder={outro ? 'Conte o motivo. Ele fica guardado.' : 'Quer contar mais? É opcional. Sem motivo, escreva o porquê e toque em Recusar.'}
        aria-label="Detalhe da recusa"
      />
      <div className={celular ? 'grid grid-cols-2 gap-2' : 'flex gap-2'}>
        <Button
          size="sm"
          variant="destructive"
          className={celular ? 'h-12 text-base' : undefined}
          disabled={enviando || !notaOk}
          onClick={() => onRecusar(outro ? 'outro' : null, nota)}
        >
          Recusar
        </Button>
        <Button size="sm" variant="ghost" className={celular ? 'h-12 text-base' : undefined} onClick={onVoltar}>
          Voltar
        </Button>
      </div>
    </div>
  );
}
