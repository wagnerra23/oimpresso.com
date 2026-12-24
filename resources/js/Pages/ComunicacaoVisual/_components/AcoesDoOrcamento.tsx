/** Repetir e marcar como perdido na lista de orçamentos salvos (US-COMVIS-030), com a função ligada na empresa. */
import { useState } from 'react';
import { router } from '@inertiajs/react';

import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Inline, Stack } from '@/Components/layout';

export interface FuncoesDoOrcamento { repetir: boolean; opcoes?: boolean; perder: Record<string, string> | null }
interface Repetido { id: number; numero: string; antes: string; depois: string }

const brl = (v: string) => Number(v).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

async function enviar(url: string, corpo: unknown): Promise<unknown> {
  const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
  const res = await fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
    body: JSON.stringify(corpo),
  });
  const data = await res.json().catch(() => null);
  if (!res.ok) throw new Error(data?.message || `Não deu certo agora (erro ${res.status}).`);
  return data;
}

export function AcoesDoOrcamento({ id, numero, aberto, funcoes }: { id: number; numero: string; aberto: boolean; funcoes: FuncoesDoOrcamento }) {
  const [ocupado, setOcupado] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const [repetido, setRepetido] = useState<Repetido | null>(null);
  const [perdendo, setPerdendo] = useState(false);
  const [motivo, setMotivo] = useState('');
  const [opcao, setOpcao] = useState<string | null>(null);

  async function agir(fn: () => Promise<void>) {
    setOcupado(true);
    setErro(null);
    try { await fn(); } catch (e) { setErro(e instanceof Error ? e.message : 'Não deu certo agora.'); } finally { setOcupado(false); }
  }

  return (
    <>
      {funcoes.repetir && (
        <Button type="button" variant="ghost" size="sm" disabled={ocupado}
          onClick={() => agir(async () => setRepetido((await enviar(`/comunicacao-visual/api/orcamentos/${id}/repetir`, {})) as Repetido))}>
          Repetir
        </Button>
      )}
      {aberto && funcoes.perder && <Button type="button" variant="ghost" size="sm" onClick={() => setPerdendo(true)}>Perdido</Button>}
      {aberto && funcoes.opcoes && opcao === null && <Button type="button" variant="ghost" size="sm" onClick={() => setOpcao('')}>Mais uma opção</Button>}
      {opcao !== null && (
        <Inline asChild wrap gap={2} className="basis-full">
          <form data-contract="nova-opcao" onSubmit={(e) => { e.preventDefault(); void agir(async () => { const r = (await enviar(`/comunicacao-visual/api/orcamentos/${id}/opcoes`, { nome: opcao })) as { id: number }; router.visit(`/comunicacao-visual?orcamento=${r.id}`); }); }}>
            <Input aria-label="Nome da opção" placeholder="Ex.: com iluminação" maxLength={60} className="w-56" value={opcao} onChange={(e) => setOpcao(e.target.value)} />
            <Button type="submit" size="sm" disabled={ocupado || opcao.trim() === ''}>Criar opção</Button>
            <Button type="button" size="sm" variant="ghost" onClick={() => setOpcao(null)}>Voltar</Button>
          </form>
        </Inline>
      )}
      {erro && !perdendo && <span role="alert" className="basis-full text-xs text-destructive">{erro}</span>}

      <Dialog open={repetido !== null} onOpenChange={(v) => { if (!v) { setRepetido(null); router.reload({ only: ['recentes'] }); } }}>
        <DialogContent data-contract="orcamento-repetido">
          <DialogHeader>
            <DialogTitle>{repetido?.numero} criado</DialogTitle>
            <DialogDescription>Mesmas peças do {numero}, com o preço de hoje. O desconto antigo não veio.</DialogDescription>
          </DialogHeader>
          {repetido && (
            <dl className="space-y-1 rounded-lg border bg-muted/30 p-4 text-sm">
              <Inline justify="between"><dt className="text-muted-foreground">Antes</dt><dd className="tabular-nums">{brl(repetido.antes)}</dd></Inline>
              <Inline justify="between"><dt className="font-medium">Hoje</dt><dd className="font-medium tabular-nums">{brl(repetido.depois)}</dd></Inline>
            </dl>
          )}
          <DialogFooter>
            <Button type="button" onClick={() => repetido && router.visit(`/comunicacao-visual?orcamento=${repetido.id}`)}>Abrir para conferir</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={perdendo} onOpenChange={setPerdendo}>
        <DialogContent data-contract="orcamento-perdido">
          <DialogHeader>
            <DialogTitle>Por que o {numero} não fechou?</DialogTitle>
            <DialogDescription>O orçamento é encerrado e o link do cliente para de funcionar.</DialogDescription>
          </DialogHeader>
          <RadioGroup value={motivo} onValueChange={setMotivo}>
            <Stack gap={2}>
              {Object.entries(funcoes.perder ?? {}).map(([k, v]) => (
                <Inline key={k} gap={2}>
                  <RadioGroupItem id={`m-${id}-${k}`} value={k} />
                  <Label htmlFor={`m-${id}-${k}`}>{v}</Label>
                </Inline>
              ))}
            </Stack>
          </RadioGroup>
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setPerdendo(false)}>Voltar</Button>
            <Button type="button" disabled={ocupado || motivo === ''}
              onClick={() => agir(async () => { await enviar(`/comunicacao-visual/api/orcamentos/${id}/perder`, { motivo }); setPerdendo(false); router.reload({ only: ['recentes'] }); })}>
              Marcar como perdido
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
