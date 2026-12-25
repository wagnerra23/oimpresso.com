// Loja/Regras — Regras da loja (/loja/regras). Liga e desliga as chaves de App\Services\Loja\RegrasDaLoja (UC-VLOJ-450 a 454).
// Grava pelo mesmo caminho do comando `loja:regras`; a tela só mostra e pede.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';

export interface Regra {
  chave: string; nome: string; texto: string; ligada: boolean; valor: number | null;
  numero: { rotulo: string; sufixo: string; casas: number; maximo: number; obrigatorio: boolean } | null;
  avisos: { texto: string; url: string | null; rotulo?: string }[];
  acao?: { texto: string; rotulo: string; url: string } | null; // passo que a própria regra oferece, só no clique (UC-VLOJ-752)
}
export interface Mudanca { id: number; nome: string; quando: string; quem: string; antes: string; depois: string; desfaz: boolean }
export interface RegrasProps {
  empresa: { id: number; nome: string }; empresas: { id: number; nome: string }[] | null;
  grupos: { nome: string; regras: Regra[] }[]; historico: Mudanca[];
}

const dataHora = (s: string) => `${s.slice(8, 10)}/${s.slice(5, 7)}/${s.slice(0, 4)} ${s.slice(11, 16)}`;

function UmaRegra({ r, empresa }: { r: Regra; empresa: number }) {
  const [numero, setNumero] = useState(r.valor ?? 0);
  const [erro, setErro] = useState('');
  const [salvando, setSalvando] = useState(false);
  async function gravar(ligar: boolean) {
    setSalvando(true);
    const resposta = await enviarJson('/loja/regras', { empresa, regra: r.chave, ligar, numero: r.numero && numero > 0 ? numero : null });
    setSalvando(false);
    if (resposta.ok) { setErro(''); router.reload({ only: ['grupos', 'historico'] }); } else setErro(Object.values(resposta.erros)[0] ?? '');
  }
  async function fazer(url: string) {
    setSalvando(true);
    const resposta = await enviarJson(url, { empresa });
    setSalvando(false);
    if (resposta.ok) { setErro(''); router.reload({ only: ['grupos'] }); } else setErro(Object.values(resposta.erros)[0] ?? '');
  }
  return (
    <li className="py-4" data-contract="regra-da-loja">
      <Inline gap={3} justify="between" align="start">
        <Stack gap={1} align="start">
          <Inline gap={2} wrap>
            <span className="font-medium" id={`regra-${r.chave}`}>{r.nome}</span>
            {r.ligada && <Badge variant="secondary">Ligada</Badge>}
          </Inline>
          <p className="text-sm text-muted-foreground">{r.texto}</p>
          {r.numero && (
            <Inline gap={2} wrap>
              <NumericInputPtBR aria-label={`${r.numero.rotulo} (${r.numero.sufixo})`} className="w-28!" precision={r.numero.casas} value={numero} onChange={setNumero} />
              <span className="text-sm">{r.numero.sufixo}</span>
              {r.ligada && <Button size="sm" variant="outline" disabled={salvando || numero === (r.valor ?? 0)} onClick={() => void gravar(true)}>Salvar número</Button>}
            </Inline>
          )}
          {r.avisos.map((a) => (
            <p key={a.texto} className="text-sm">
              <strong>{a.rotulo ?? (r.ligada ? 'Falta:' : 'Antes de ligar:')}</strong> {a.texto} {a.url && <a className="underline" href={a.url}>Abrir</a>}
            </p>
          ))}
          {r.acao && (
            <Inline gap={2} wrap>
              <span className="text-sm">{r.acao.texto}</span>
              <Button size="sm" variant="outline" disabled={salvando} onClick={() => void fazer(r.acao!.url)}>{salvando ? 'Gravando…' : r.acao.rotulo}</Button>
            </Inline>
          )}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        </Stack>
        <Switch aria-labelledby={`regra-${r.chave}`} checked={r.ligada} disabled={salvando} onCheckedChange={(v) => void gravar(v)} />
      </Inline>
    </li>
  );
}

export default function Regras({ empresa, empresas, grupos, historico }: RegrasProps) {
  const [erro, setErro] = useState('');
  async function desfazer(id: number) {
    const r = await enviarJson('/loja/regras/desfazer', { empresa: empresa.id, id });
    if (r.ok) { setErro(''); router.reload({ only: ['grupos', 'historico'] }); } else setErro(Object.values(r.erros)[0] ?? '');
  }
  return (
    <>
      <Head title="Regras da loja" />
      <PageHeader
        title="Regras da loja"
        subtitle={`O que está ligado em ${empresa.nome}. Regra desligada não muda nada.`}
        actions={empresas && (
          <Select value={String(empresa.id)} onValueChange={(v) => router.get('/loja/regras', { empresa: v })}>
            <SelectTrigger aria-label="Empresa" className="w-64"><SelectValue /></SelectTrigger>
            <SelectContent>{empresas.map((e) => <SelectItem key={e.id} value={String(e.id)}>{e.nome}</SelectItem>)}</SelectContent>
          </Select>
        )}
      />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {empresas && <Alert><AlertDescription>Você está mexendo na empresa {empresa.nome}. A mudança vale na hora para todos os usuários dela.</AlertDescription></Alert>}
        {grupos.map((g) => (
          <Card key={g.nome}>
            <CardHeader><CardTitle className="text-base">{g.nome}</CardTitle></CardHeader>
            <CardContent>
              <ul className="divide-y divide-border">
                {g.regras.map((r) => <UmaRegra key={`${empresa.id}-${r.chave}-${r.valor ?? ''}`} r={r} empresa={empresa.id} />)}
              </ul>
            </CardContent>
          </Card>
        ))}
        <Card>
          <CardHeader><CardTitle className="text-base">Quem mudou o quê</CardTitle></CardHeader>
          <CardContent>
            {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
            {historico.length === 0
              ? <EmptyState icon="history" title="Nenhuma mudança ainda" description="Quando alguém ligar ou desligar uma regra, aparece aqui." />
              : (
                <ul className="divide-y divide-border">
                  {historico.map((m) => (
                    <li key={m.id} className="py-3">
                      <Inline gap={3} justify="between" wrap>
                        <Stack gap={0} align="start">
                          <span className="text-sm"><strong>{m.nome}</strong>: de {m.antes} para {m.depois}</span>
                          <span className="text-xs text-muted-foreground">{m.quem}, {dataHora(m.quando)}</span>
                        </Stack>
                        {m.desfaz && <Button size="sm" variant="outline" aria-label={`Desfazer ${m.nome}`} onClick={() => void desfazer(m.id)}>Desfazer</Button>}
                      </Inline>
                    </li>
                  ))}
                </ul>
              )}
          </CardContent>
        </Card>
      </Stack>
    </>
  );
}

Regras.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
