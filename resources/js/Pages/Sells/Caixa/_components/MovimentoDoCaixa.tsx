// US-FIN-099 — retirada (sangria) e reforço (suprimento) do caixa aberto, na empresa que ligou a função.
// Nenhuma conta aqui: o esperado volta pronto do servidor.

import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { novaChaveDeEnvio } from '@/Lib/chave-de-envio';
import { parseDecimalPtBR } from '@/Lib/numberPtBR';

export function MovimentoDoCaixa({ turnoId }: { turnoId: number }) {
  const [tipo, setTipo] = useState<'sangria' | 'suprimento'>('sangria');
  const [valor, setValor] = useState('');
  const [motivo, setMotivo] = useState('');
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);
  const chave = useRef(novaChaveDeEnvio()); // reenviar o mesmo movimento conta uma vez

  const enviar = () => {
    const n = parseDecimalPtBR(valor);
    if (!Number.isFinite(n) || n <= 0 || motivo.trim() === '') {
      setErro('Informe o valor e o motivo.');
      return;
    }
    setErro(null);
    setEnviando(true);
    router.post(`/financeiro/caixa/${turnoId}/movimentos`, { tipo, valor: Math.round(n * 100) / 100, motivo, idempotency_key: chave.current }, {
      preserveScroll: true,
      onSuccess: () => { chave.current = novaChaveDeEnvio(); setValor(''); setMotivo(''); router.reload({ only: ['turno'] }); },
      onError: (e) => setErro(Object.values(e)[0] ?? 'Não foi possível registrar.'),
      onFinish: () => setEnviando(false),
    });
  };

  return (
    <>
      <h4 className="vc-sub-h">Retirada ou reforço</h4>
      <table className="vc-pay-table" aria-label="Registrar retirada ou reforço">
        <tbody>
          <tr>
            <td><label htmlFor="vc-mov-tipo">Tipo</label></td>
            <td className="vc-num">
              {/* eslint-disable-next-line no-restricted-syntax -- mesmo campo nativo (.vc-date) dos vizinhos desta tela */}
              <select id="vc-mov-tipo" className="vc-date" value={tipo} onChange={(e) => setTipo(e.target.value as 'sangria' | 'suprimento')}>
                <option value="sangria">Retirada (sangria)</option>
                <option value="suprimento">Reforço (suprimento)</option>
              </select>
            </td>
          </tr>
          <tr>
            <td><label htmlFor="vc-mov-valor">Valor em dinheiro</label></td>
            <td className="vc-num"><input id="vc-mov-valor" className="vc-date" inputMode="decimal" placeholder="0,00" value={valor} onChange={(e) => setValor(e.target.value)} /></td>
          </tr>
          <tr>
            <td><label htmlFor="vc-mov-motivo">Motivo</label></td>
            <td className="vc-num"><input id="vc-mov-motivo" className="vc-date" maxLength={255} placeholder="Ex.: levar ao cofre" value={motivo} onChange={(e) => setMotivo(e.target.value)} /></td>
          </tr>
        </tbody>
      </table>
      {erro && <p className="vc-empty" role="alert">{erro}</p>}
      <Button type="button" size="sm" variant="outline" onClick={enviar} disabled={enviando}>
        {enviando ? 'Registrando…' : tipo === 'sangria' ? 'Registrar retirada' : 'Registrar reforço'}
      </Button>
    </>
  );
}
