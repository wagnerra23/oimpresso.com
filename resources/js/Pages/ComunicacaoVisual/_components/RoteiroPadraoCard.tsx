// Roteiro padrão da OS da gráfica (US-COMVIS-003 · decisão [W] 2026-10-26).
// Toda OS que nasce do orçamento recebe as etapas deste roteiro e entra no quadro do PCP.
// Fala com GET/PUT /comunicacao-visual/api/roteiro-padrao (só quem cuida do catálogo).
import { useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import { Route } from 'lucide-react';

import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Inline, Stack } from '@/Components/layout';

interface Roteiro {
  id: number;
  nome: string;
  familia: string;
}

const NENHUM = '__nenhum__';

interface Resposta { roteiro_id: number | null; roteiros?: Roteiro[]; veiculo_roteiro_id?: number | null }
async function api(method: 'GET' | 'PUT' | 'POST', body?: unknown, caminho = ''): Promise<Resposta> {
  const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
  const res = await fetch(`/comunicacao-visual/api/roteiro-padrao${caminho}`, {
    method,
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
    body: body === undefined ? undefined : JSON.stringify(body),
  });
  const data = await res.json().catch(() => null);
  if (!res.ok) {
    throw new Error((data && data.message) || `Não consegui falar com o servidor agora (erro ${res.status}).`);
  }
  return data;
}

export function RoteiroPadraoCard() {
  const [roteiros, setRoteiros] = useState<Roteiro[] | null>(null);
  const [atual, setAtual] = useState<string>(NENHUM);
  const [escolhido, setEscolhido] = useState<string>(NENHUM);
  const [salvando, setSalvando] = useState(false);
  /** undefined = envelopamento desligado nesta empresa. */
  const [veiculo, setVeiculo] = useState<string | undefined>(undefined);
  const [msg, setMsg] = useState<{ tipo: 'ok' | 'erro'; texto: string } | null>(null);

  useEffect(() => {
    api('GET')
      .then((r) => {
        const v = r.roteiro_id ? String(r.roteiro_id) : NENHUM;
        setRoteiros(r.roteiros ?? []);
        lerVeiculo(r);
        setAtual(v);
        setEscolhido(v);
      })
      .catch((e: Error) => {
        setRoteiros([]);
        setMsg({ tipo: 'erro', texto: e.message });
      });
  }, []);

  function lerVeiculo(r: Resposta) {
    if (r.veiculo_roteiro_id !== undefined) setVeiculo(r.veiculo_roteiro_id ? String(r.veiculo_roteiro_id) : NENHUM);
    if (r.roteiros) setRoteiros(r.roteiros);
  }
  async function salvarVeiculo(f: () => Promise<Resposta>) {
    setSalvando(true);
    setMsg(null);
    try {
      lerVeiculo(await f());
      setMsg({ tipo: 'ok', texto: 'Quando o veículo chega, a OS passa a ter as etapas dele.' });
    } catch (e) {
      setMsg({ tipo: 'erro', texto: e instanceof Error ? e.message : 'Falha inesperada ao salvar.' });
    } finally {
      setSalvando(false);
    }
  }

  async function salvar() {
    setSalvando(true);
    setMsg(null);
    try {
      const r = await api('PUT', { roteiro_id: escolhido === NENHUM ? null : Number(escolhido) });
      const v = r.roteiro_id ? String(r.roteiro_id) : NENHUM;
      setAtual(v);
      setEscolhido(v);
      setMsg({ tipo: 'ok', texto: v === NENHUM ? 'As OS novas nascem sem etapas.' : 'As OS novas já nascem com este roteiro.' });
    } catch (e) {
      setMsg({ tipo: 'erro', texto: e instanceof Error ? e.message : 'Falha inesperada ao salvar.' });
    } finally {
      setSalvando(false);
    }
  }

  return (
    <Card data-contract="roteiro-padrao">
      <CardHeader>
        <CardTitle className="text-sm font-medium">
          <Inline asChild>
            <span>
              <Route className="h-4 w-4 text-primary" aria-hidden="true" />
              Roteiro da produção
            </span>
          </Inline>
        </CardTitle>
      </CardHeader>
      <CardContent className="space-y-3">
        <p className="text-sm text-muted-foreground">
          Toda OS que nasce de um orçamento aprovado recebe as etapas deste roteiro e aparece no quadro da produção.
        </p>
        {roteiros === null ? (
          <p className="text-sm text-muted-foreground">Carregando roteiros…</p>
        ) : roteiros.length === 0 && !msg ? (
          <p className="text-sm text-muted-foreground">
            Nenhum roteiro ativo.{' '}
            <Link href="/producao/roteiros" className="text-primary underline-offset-2 hover:underline">Cadastre um em Roteiros da produção</Link>.
          </p>
        ) : (
          <Stack gap={2} className="sm:flex-row sm:items-end">
            <div className="flex-1 space-y-1">
              <Label htmlFor="roteiro-padrao">Roteiro padrão</Label>
              <Select value={escolhido} onValueChange={setEscolhido}>
                <SelectTrigger id="roteiro-padrao">
                  <SelectValue placeholder="Escolha um roteiro" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value={NENHUM}>Nenhum (OS nasce sem etapas)</SelectItem>
                  {roteiros.map((r) => (
                    <SafeSelectItem key={r.id} value={String(r.id)}>
                      {r.nome} · {r.familia}
                    </SafeSelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <Button type="button" onClick={salvar} disabled={salvando || escolhido === atual}>
              {salvando ? 'Salvando…' : 'Salvar roteiro'}
            </Button>
          </Stack>
        )}
        {veiculo !== undefined && roteiros !== null && (
          <Stack gap={2} data-contract="roteiro-do-veiculo">
            <Label htmlFor="roteiro-veiculo">Roteiro do envelopamento de veículo</Label>
            <Select value={veiculo} disabled={salvando} onValueChange={(v) => void salvarVeiculo(() => api('PUT', { veiculo_roteiro_id: v === NENHUM ? null : Number(v) }))}>
              <SelectTrigger id="roteiro-veiculo"><SelectValue placeholder="Escolha um roteiro" /></SelectTrigger>
              <SelectContent>
                <SelectItem value={NENHUM}>O mesmo das outras OS</SelectItem>
                {roteiros.map((r) => <SafeSelectItem key={r.id} value={String(r.id)}>{r.nome} · {r.familia}</SafeSelectItem>)}
              </SelectContent>
            </Select>
            {veiculo === NENHUM && <div><Button type="button" size="sm" variant="outline" disabled={salvando} onClick={() => void salvarVeiculo(() => api('POST', {}, '/envelopamento'))}>Criar com limpar, desmontar, aplicar, montar e conferir</Button></div>}
          </Stack>
        )}
        {msg && (
          <p role="status" className={msg.tipo === 'erro' ? 'text-sm text-destructive' : 'text-sm text-muted-foreground'}>
            {msg.texto}
          </p>
        )}
      </CardContent>
    </Card>
  );
}
