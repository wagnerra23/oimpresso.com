// Aviso de "sem internet" e a fila de vendas guardadas neste computador (chave `venda_sem_internet`; sem ela não aparece).
import { useCallback, useEffect, useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Inline, Stack } from '@/Components/layout';
import { chaveDaFila, enviarFila, filasDeOutros, lerFila, tirarDaFila, type VendaGuardada } from './semInternet';

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
/** Há quanto tempo a venda foi feita: vale em qualquer fuso e com o relógio do computador errado (UC-VLOJ-713). */
const ha = (iso: string) => {
  const min = Math.max(0, Math.round((Date.now() - Date.parse(iso)) / 60000));
  if (min < 1) return 'Agora';
  if (min < 60) return `Há ${min} min`;
  return min < 48 * 60 ? `Há ${Math.round(min / 60)} h` : `Há ${Math.round(min / 1440)} dias`;
};

export default function FilaSemInternet({ empresa, pessoa, versao }: { empresa: number | string; pessoa: number | string; versao: number }) {
  const chave = chaveDaFila(empresa, pessoa);
  const [fila, setFila] = useState<VendaGuardada[]>(() => lerFila(chave));
  const [ligada, setLigada] = useState(() => navigator.onLine !== false);
  const [enviando, setEnviando] = useState(false);
  const [aviso, setAviso] = useState('');
  const [deOutro, setDeOutro] = useState(false);
  const [tirando, setTirando] = useState<string | null>(null);
  const outros = filasDeOutros(empresa, pessoa);

  const enviar = useCallback(async (uuid?: string) => {
    setEnviando(true);
    const r = await enviarFila(chave, uuid);
    setEnviando(false);
    setFila(lerFila(chave));
    setDeOutro(r.deOutro === true);
    if (r.enviadas > 0) setAviso(`${r.enviadas} ${r.enviadas === 1 ? 'venda enviada' : 'vendas enviadas'}.`);
  }, [chave]);

  useEffect(() => { setFila(lerFila(chave)); }, [chave, versao]);
  useEffect(() => {
    const voltou = () => { setLigada(true); void enviar(); };
    const caiu = () => { setLigada(false); setAviso(''); };
    window.addEventListener('online', voltou);
    window.addEventListener('offline', caiu);
    void enviar();
    // Wi-fi ligado sem internet não avisa quando volta: tenta de novo enquanto houver venda na fila.
    const t = window.setInterval(() => { if (lerFila(chave).some((v) => v.erro === null)) void enviar(); }, 30000);
    return () => { window.removeEventListener('online', voltou); window.removeEventListener('offline', caiu); window.clearInterval(t); };
  }, [chave, enviar]);

  if (ligada && fila.length === 0 && outros === 0 && !aviso) return null;
  return (
    <Stack gap={2} align="stretch" className="mx-4 mt-4 rounded-md border border-border bg-muted p-3 md:mx-6" data-testid="fila-sem-internet">
      {!ligada && <p role="alert" className="text-sm font-medium">Sem internet. Pode continuar vendendo com pagamento na hora: a venda fica guardada neste computador e é enviada quando voltar.</p>}
      {aviso && <p role="status" className="text-sm">{aviso}</p>}
      {deOutro && fila.length > 0 && <p role="alert" className="text-sm font-medium">Outra pessoa entrou no sistema neste computador. Estas vendas são de quem estava nesta tela: entre com o usuário dela, e elas saem sozinhas.</p>}
      {outros > 0 && <p className="text-sm">Há {outros} {outros === 1 ? 'venda guardada' : 'vendas guardadas'} por outra pessoa neste computador. Ela precisa entrar com o próprio usuário para enviar.</p>}
      {fila.length > 0 && (
        <>
          <Inline gap={2} justify="between" wrap>
            <p className="text-sm font-medium">{fila.length} {fila.length === 1 ? 'venda esperando' : 'vendas esperando'} para enviar. Não limpe os dados do navegador.</p>
            <Button type="button" size="sm" variant="outline" disabled={enviando} onClick={() => void enviar()}>{enviando ? 'Enviando…' : 'Enviar agora'}</Button>
          </Inline>
          <ul className="divide-y divide-border">
            {fila.map((v) => (
              <li key={v.uuid} className="py-2">
                <Inline gap={2} justify="between" wrap>
                  <Stack gap={0} align="start">
                    <span className="text-sm">{ha(v.vendidaEm)} · {v.cliente} · {v.pecas} {v.pecas === 1 ? 'peça' : 'peças'} · {brl(v.total)} {v.erro && <Badge variant="danger">Não entrou</Badge>}</span>
                    {v.erro && <span className="text-xs text-destructive">{v.erro}</span>}
                  </Stack>
                  {v.erro && (
                    <Inline gap={2} wrap>
                      <Button type="button" size="sm" variant="outline" disabled={enviando} onClick={() => void enviar(v.uuid)}>Tentar de novo</Button>
                      {tirando === v.uuid
                        ? <Button type="button" size="sm" variant="destructive" onClick={() => { tirarDaFila(chave, v.uuid); setTirando(null); setFila(lerFila(chave)); }}>Já lancei à mão, apagar</Button>
                        : <Button type="button" size="sm" variant="ghost" onClick={() => setTirando(v.uuid)}>Tirar da fila</Button>}
                    </Inline>
                  )}
                </Inline>
              </li>
            ))}
          </ul>
        </>
      )}
    </Stack>
  );
}
