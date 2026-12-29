// Saldos do Bloco K (K200 e K280): mostra o que vai no arquivo do mês e guarda o arquivo entregue. Função por empresa.
import { Boxes } from 'lucide-react';
import { useState } from 'react';

import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

interface Correcao { dia: string; codigo: string; a_mais: number; a_menos: number }
interface Resumo { itens: number; com_terceiros: number; de_terceiros: number; correcoes: Correcao[]; avisos: string[]; guardado: boolean }

const qtd = (v: number) => v.toLocaleString('pt-BR', { maximumFractionDigits: 3 });
const dia = (iso: string) => iso.split('-').reverse().join('/');

export default function SpedSaldos({ mesIso, rotulo }: { mesIso: string; rotulo: string }) {
  const [estado, setEstado] = useState<'parado' | 'lendo' | { erro: string } | Resumo>('parado');
  const [envio, setEnvio] = useState<{ enviando: boolean; texto: string; trocarPor?: File }>({ enviando: false, texto: '' });
  const [ano, mes] = mesIso.split('-');

  const abrir = async () => {
    setEstado('lendo');
    setEnvio({ enviando: false, texto: '' });
    try {
      const r = await fetch(`/fiscal/sped/saldos/${ano}/${Number(mes)}`, { headers: { Accept: 'application/json' } });
      const corpo = await r.json();
      setEstado(r.ok ? corpo : { erro: corpo.message || `O sistema respondeu ${r.status}.` });
    } catch {
      setEstado({ erro: 'Sem resposta do sistema. Tente de novo.' });
    }
  };

  const guardar = async (arquivo: File | undefined, substituir = false) => {
    if (!arquivo || envio.enviando) return;
    setEnvio({ enviando: true, texto: 'Lendo o arquivo…' });
    const dados = new FormData();
    dados.append('arquivo', arquivo);
    dados.append('mes', mesIso);
    if (substituir) dados.append('substituir', '1');
    try {
      const r = await fetch('/fiscal/sped/entregue', {
        method: 'POST', body: dados,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' },
      });
      const corpo = await r.json();
      if (r.status === 409 && corpo.confirmar) {
        setEnvio({ enviando: false, texto: corpo.message, trocarPor: arquivo });
        return;
      }
      if (r.ok) setEstado((e) => (typeof e === 'object' && 'itens' in e ? { ...e, guardado: true } : e));
      setEnvio({ enviando: false, texto: !r.ok ? corpo.message || `O sistema respondeu ${r.status}.`
        : corpo.saldos === null ? `Arquivo de ${corpo.mes} guardado. Ele não tinha saldo de estoque.` : `Arquivo de ${corpo.mes} guardado, com ${corpo.saldos} saldos.` });
    } catch {
      setEnvio({ enviando: false, texto: 'Sem resposta do sistema. Tente de novo.' });
    }
  };

  return (
    <>
      <Button type="button" variant="cowork-ghost" onClick={() => void abrir()} disabled={estado === 'lendo'}>
        <Boxes size={13} /> {estado === 'lendo' ? 'Lendo…' : 'Saldos de estoque'}
      </Button>
      <Dialog open={typeof estado === 'object'} onOpenChange={(v) => { if (!v) setEstado('parado'); }}>
        <DialogContent aria-describedby={undefined}>
          <DialogHeader><DialogTitle>Saldos de estoque de {rotulo}</DialogTitle></DialogHeader>
          {typeof estado === 'object' && ('erro' in estado
            ? <p role="alert">{estado.erro}</p>
            : (
              <Stack gap={3}>
                <p>
                  {estado.itens === 0 ? 'Nenhum saldo no último dia do mês.' : `${estado.itens} saldos no último dia do mês`}
                  {estado.itens > 0 && `: ${estado.com_terceiros} seus com terceiros e ${estado.de_terceiros} de terceiros com você.`}
                </p>
                {estado.correcoes.length > 0 && (
                  <Stack gap={2}>
                    <p><b>Correções de mês já entregue</b></p>
                    <Stack asChild gap={1} className="max-h-40 overflow-y-auto"><ul>
                      {estado.correcoes.map((c, i) => (
                        <li key={`${c.dia}-${c.codigo}-${i}`} className="text-sm">
                          {c.codigo}, em {dia(c.dia)}: {c.a_mais > 0 ? `${qtd(c.a_mais)} a mais` : `${qtd(c.a_menos)} a menos`}
                        </li>
                      ))}
                    </ul></Stack>
                  </Stack>
                )}
                {estado.avisos.length > 0 && (
                  <Stack gap={2}>
                    <p><b>Antes de entregar, com o seu contador</b></p>
                    <Stack asChild gap={1} className="max-h-40 overflow-y-auto"><ul>
                      {estado.avisos.map((a) => <li key={a} className="text-sm">{a}</li>)}
                    </ul></Stack>
                  </Stack>
                )}
                <div>
                  <Label htmlFor="sped_entregue">Guardar o arquivo entregue à Receita</Label>
                  <Input id="sped_entregue" type="file" accept=".txt" disabled={envio.enviando} onChange={(e) => { void guardar(e.target.files?.[0]); e.target.value = ''; }} />
                  <small className="text-muted-foreground">
                    {estado.guardado ? 'O deste mês já está guardado. Outro só entra no lugar se você confirmar.' : 'É por ele que o sistema sabe o que corrigir depois.'}
                  </small>
                  {envio.texto && <p role="status" className="text-sm">{envio.texto}</p>}
                  {envio.trocarPor && (
                    <Inline gap={2}>
                      <Button type="button" variant="outline" onClick={() => setEnvio({ enviando: false, texto: 'O arquivo guardado continua o mesmo.' })}>Manter o guardado</Button>
                      <Button type="button" onClick={() => void guardar(envio.trocarPor, true)}>Trocar pelo novo</Button>
                    </Inline>
                  )}
                </div>
              </Stack>
            ))}
        </DialogContent>
      </Dialog>
    </>
  );
}
