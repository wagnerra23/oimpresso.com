// Loja/Autoatendimento — o cliente passa as próprias peças (/loja/autoatendimento). Chave `autoatendimento` (UC-VLOJ-680 a 687).
// Tela cheia, sem menu e sem login: o aparelho se identifica pelo código que a gerente digitou uma vez. Preço, total e
// pagamento são sempre do servidor, e nada do cliente anterior fica na tela.
import { Head } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Container, Inline, Stack } from '@/Components/layout';
import Fechar from './_components/Fechar';
import Pagar from './_components/Pagar';
import Sacola from './_components/Sacola';
import { pedir, type Estado } from './_components/terminal';

export interface AutoatendimentoProps { terminal: { nome: string; loja: string; empresa: string; pix: boolean; prefixo: string } | null; estado: Estado | null }

/** Segundos parados antes de limpar a tela para o próximo cliente. */
const PARADO: Partial<Record<Estado['situacao'], number>> = { montando: 120, aguardando: 180, pago: 20, cancelado: 30, expirado: 15, abandonado: 1 };
const AVISA_ANTES = 20;

function Ativar() {
  const [codigo, setCodigo] = useState('');
  const [erro, setErro] = useState('');
  async function ligar() {
    const r = await pedir('ativar', { codigo });
    if (r.ok) window.location.reload(); else setErro(r.mensagem);
  }
  return (
    <form onSubmit={(e) => { e.preventDefault(); void ligar(); }}>
      <Stack gap={4} align="stretch">
        <h1 className="text-3xl font-semibold">Ligar este terminal</h1>
        <Label htmlFor="auto-ativar" className="text-lg">Código que aparece para a gerente em Vendas, Autoatendimento</Label>
        <Input id="auto-ativar" className="h-14 text-2xl uppercase tracking-widest" autoComplete="off" autoFocus maxLength={12} value={codigo} onChange={(e) => setCodigo(e.target.value)} />
        <p className="text-lg text-muted-foreground">Faça isto no aparelho que vai ficar com os clientes. Quem estiver no sistema neste navegador sai dele.</p>
        {erro && <p role="alert" className="text-lg text-destructive">{erro}</p>}
        <Button type="submit" className="h-14 text-lg" disabled={codigo.trim().length < 8}>Ligar</Button>
      </Stack>
    </form>
  );
}

export default function Autoatendimento({ terminal, estado: inicial }: AutoatendimentoProps) {
  const [estado, setEstado] = useState<Estado | null>(inicial);
  const [fechando, setFechando] = useState(false);
  const [ocupado, setOcupado] = useState(false);
  const [erro, setErro] = useState('');
  const [falta, setFalta] = useState<number | null>(null);
  const toque = useRef(Date.now());

  const fazer = useCallback(async (rota: string, corpo: Record<string, unknown>) => {
    setOcupado(true);
    const r = await pedir(rota, corpo);
    setOcupado(false);
    toque.current = Date.now();
    if (r.ok) { setEstado(r.dados); setErro(''); if (r.dados.situacao !== 'montando') setFechando(false); } else setErro(r.mensagem);
  }, []);
  const proximo = useCallback(() => { setFechando(false); void fazer('recomecar', {}); }, [fazer]);

  // Pergunta ao servidor quando a resposta depende de outra pessoa; parado, só de minuto em minuto, para a sessão não vencer.
  const situacao = estado?.situacao;
  const espera = situacao === 'aguardando' || !!estado?.chamou || !!estado?.itens.some((i) => i.tirar);
  useEffect(() => {
    if (!terminal) return undefined;
    const t = window.setInterval(() => { void pedir('estado').then((r) => { if (r.ok) setEstado(r.dados); }); }, espera ? 3000 : 60000);
    return () => window.clearInterval(t);
  }, [terminal, espera]);

  // Abandono: avisa e limpa. Quem está esperando a atendente não é abandono.
  const limite = estado?.conferir || estado?.chamou || estado?.itens.some((i) => i.tirar) ? undefined : situacao && PARADO[situacao];
  useEffect(() => {
    setFalta(null);
    toque.current = Date.now();
    if (!limite) return undefined;
    const mexeu = () => { toque.current = Date.now(); setFalta(null); };
    window.addEventListener('pointerdown', mexeu);
    window.addEventListener('keydown', mexeu);
    const t = window.setInterval(() => {
      const resta = Math.ceil(limite - (Date.now() - toque.current) / 1000);
      if (resta <= 0) proximo(); else setFalta(resta <= AVISA_ANTES && situacao === 'montando' ? resta : null);
    }, 1000);
    return () => { window.clearInterval(t); window.removeEventListener('pointerdown', mexeu); window.removeEventListener('keydown', mexeu); };
  }, [limite, situacao, proximo]);

  return (
    <div className="min-h-dvh bg-background text-foreground">
      <Head title="Autoatendimento" />
      <Container size="md" className="py-8">
        {!terminal || !estado ? <Ativar /> : (
          <Stack gap={6} align="stretch">
            <Inline gap={3} justify="between" wrap>
              <h1 className="text-2xl font-semibold">{terminal.empresa}</h1>
              <Button variant="outline" className="h-12 text-base" onClick={() => void fazer('chamar', { chamar: !estado.chamou })}>{estado.chamou ? 'A atendente está vindo' : 'Chamar a atendente'}</Button>
            </Inline>
            {erro && <p role="alert" className="rounded-lg border border-destructive p-4 text-xl text-destructive">{erro}</p>}
            {falta !== null && <p role="alert" className="rounded-lg border border-border p-4 text-xl">Ainda está aí? A tela limpa em {falta} segundos. Toque para continuar.</p>}
            {(situacao === 'vazio' || situacao === 'montando') && (fechando
              ? <Fechar estado={estado} ocupado={ocupado} onVoltar={() => setFechando(false)} onConfirmar={(d) => void fazer('fechar', d)} />
              : <Sacola estado={estado} ocupado={ocupado} onLer={(codigo) => void fazer('ler', { codigo })} onTirar={(v, manter) => void fazer('tirar', { variation_id: v, manter })} onFechar={() => { setErro(''); setFechando(true); }} onDesistir={proximo} />)}
            {situacao === 'aguardando' && <Pagar estado={estado} pix={terminal.pix} prefixo={terminal.prefixo} onProximo={proximo} />}
            {situacao === 'pago' && (
              <Stack gap={4} align="center" className="text-center">
                <h2 className="text-3xl font-semibold" role="status">Pago. Obrigado!</h2>
                <p className="text-xl">Peça para a atendente tirar o alarme das peças e entregar o cupom. Pedido {estado.codigo}.</p>
                <Button className="h-14 px-8 text-lg" onClick={proximo}>Terminar</Button>
              </Stack>
            )}
            {(situacao === 'cancelado' || situacao === 'expirado' || situacao === 'abandonado') && (
              <Stack gap={4} align="center" className="text-center">
                <h2 className="text-3xl font-semibold" role="status">{situacao === 'expirado' ? 'O tempo para pagar acabou' : 'Este pedido foi cancelado'}</h2>
                <p className="text-xl">{estado.motivo ?? 'Passe as peças de novo, se ainda quiser.'}</p>
                <Button className="h-14 px-8 text-lg" onClick={proximo}>Começar de novo</Button>
              </Stack>
            )}
          </Stack>
        )}
      </Container>
    </div>
  );
}
