/**
 * Regras de preço na calculadora (US-COMVIS-032 e 033). Só aparece com a função "regras_preco" ligada.
 *
 * A tela escolhe; quem faz a conta é o servidor. O preço da regra, a chapa inteira, a urgência e o pedido mínimo
 * voltam na conferência, que com a função ligada roda sozinha.
 */
import { useState, type ReactNode } from 'react';

import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Grid, Inline, Stack } from '@/Components/layout';

export interface Regra {
  id: number; tipo: string; nome: string; modo: string; valor: number; a_partir_de: number; fator?: number | null;
  material_id: number | null; contato_id: number | null; cliente: string | null; vale_de: string | null; vale_ate: string | null; ativo: boolean;
}
export interface Modelo { id: number; nome: string; ativo: boolean; pecas: { descricao: string; material_id: number; forma: string; medida_m: number; quantidade: number }[] }
export interface RegrasDePreco { tipos: Record<string, { nome: string; modos: string[] }>; regras: Regra[]; modelos: Modelo[] }
/** Componentes da instalação que a pessoa preenche; o valor vem do servidor. */
export interface Componentes { km: number; pessoas: number; horas: number; altura_m: number; equipamentos: number[]; dias_equipamento?: number; horarios?: number[]; diarias?: number; noites?: number }

const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const num = (n: number) => n.toLocaleString('pt-BR', { maximumFractionDigits: 3 });
const efeito = (r: Regra) => (r.modo === 'percentual' ? `+${num(r.valor)}%` : `${brl(r.valor)}${{ m2: '/m²', metro: '/m', barra: ' a barra' }[r.modo] ?? (r.tipo === 'led' ? ' o módulo' : '')}`);

export interface EscolhasDaPeca { preco_automatico?: boolean; material_do_cliente?: boolean; regras?: number[]; regra_peca_id?: number | null }
export interface ContaDaPeca { preco_unitario_m2: number; regra_do_preco?: string | null; preco_origem?: string; chapas?: number | null; sobra_m2?: number | null }

/** Subtotal da peça cobrada por unidade (letra pela altura, parte de veículo), espelho de RegrasDePreco::porPeca no servidor.
 *  Nulo = cobra por m², ou a letra é menor que a menor da tabela (o servidor recusa). */
export function subtotalPorPeca(peca: { regra_peca_id?: number | null; altura_m: number; quantidade: number }, regras: Regra[]): number | null {
  const r = regras.find((x) => x.id === peca.regra_peca_id);
  if (!r) return null;
  const faixa = r.tipo !== 'letra' ? r : regras.filter((x) => x.tipo === 'letra' && x.nome === r.nome && x.a_partir_de <= Math.round(peca.altura_m * 1e5) / 1e3)
    .sort((a, b) => b.a_partir_de - a.a_partir_de)[0];
  return faixa ? Math.round(faixa.valor * peca.quantidade * 100) / 100 : null;
}

/** Linha de escolhas de uma peça, embaixo das medidas. */
export function RegrasNaPeca({ id, peca, temMaterial, regras, conta, editavel, mudar }: {
  id: string; peca: EscolhasDaPeca; temMaterial: boolean; regras: RegrasDePreco; conta?: ContaDaPeca; editavel: boolean; mudar: (p: EscolhasDaPeca) => void;
}) {
  const opcoes = regras.regras.filter((r) => ['dificuldade', 'impressao', 'estrutura', 'led'].includes(r.tipo));
  // US-COMVIS-066: letra caixa (uma linha por família, a faixa sai da altura) e parte de veículo.
  const porPeca = regras.regras.filter((r, i, l) => r.tipo === 'veiculo' || (r.tipo === 'letra' && l.findIndex((x) => x.tipo === 'letra' && x.nome === r.nome) === i));
  const escolhidas = peca.regras ?? [];
  const daRegra = conta?.preco_origem === 'faixa' || conta?.preco_origem === 'contrato';
  return (
    <div data-contract="regras-item" className="col-span-2 md:col-span-12">
      <Inline wrap gap={4}>
        {porPeca.length > 0 && (
          <Select value={peca.regra_peca_id ? String(porPeca.find((r) => r.id === peca.regra_peca_id)?.id ?? porPeca.find((r) => r.nome === regras.regras.find((x) => x.id === peca.regra_peca_id)?.nome)?.id ?? '') : 'm2'} disabled={!editavel} onValueChange={(v) => mudar({ regra_peca_id: v === 'm2' ? null : Number(v) })}>
            <SelectTrigger aria-label="Como cobra esta peça" className="h-8 w-56"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="m2">Cobra por m²</SelectItem>
              {porPeca.map((r) => <SelectItem key={r.id} value={String(r.id)}>{r.nome}{r.tipo === 'letra' ? ', por letra' : ` ${brl(r.valor)}`}</SelectItem>)}
            </SelectContent>
          </Select>
        )}
        {temMaterial && !peca.regra_peca_id && (
          <>
            <Marcar id={`auto-${id}`} marcado={!!peca.preco_automatico} travado={!editavel} aoMudar={(v) => mudar({ preco_automatico: v })}>Preço da tabela ou da regra</Marcar>
            <Marcar id={`trouxe-${id}`} marcado={!!peca.material_do_cliente} travado={!editavel} aoMudar={(v) => mudar({ material_do_cliente: v })}>Cliente traz o material</Marcar>
          </>
        )}
        {opcoes.map((r) => (
          <Marcar key={r.id} id={`r-${id}-${r.id}`} marcado={escolhidas.includes(r.id)} travado={!editavel}
            aoMudar={(v) => mudar({ regras: v ? [...escolhidas, r.id] : escolhidas.filter((x) => x !== r.id) })}>
            {r.nome} <span className="tabular-nums text-muted-foreground">{efeito(r)}</span>
          </Marcar>
        ))}
      </Inline>
      {conta && (daRegra || conta.chapas != null) && (
        <p className="mt-1 text-xs text-muted-foreground">
          {daRegra && (<>{conta.regra_do_preco}: <span className="tabular-nums text-foreground">{brl(conta.preco_unitario_m2)}/m²</span></>)}
          {daRegra && conta.chapas != null && ' · '}
          {conta.chapas != null && `${conta.chapas} ${conta.chapas === 1 ? 'chapa inteira' : 'chapas inteiras'}, sobra de ${num(conta.sobra_m2 ?? 0)} m²`}
        </p>
      )}
    </div>
  );
}

function Marcar({ id, marcado, travado, aoMudar, children }: { id: string; marcado: boolean; travado: boolean; aoMudar: (v: boolean) => void; children: ReactNode }) {
  return (
    <Inline gap={2}>
      <Checkbox id={id} checked={marcado} disabled={travado} onCheckedChange={(v) => aoMudar(v === true)} />
      <Label htmlFor={id} className="text-xs font-normal">{children}</Label>
    </Inline>
  );
}

/** Urgência e instalação por componente, valendo para o orçamento inteiro. */
export function RegrasDoOrcamento({ regras, urgencia, setUrgencia, instalacao, setInstalacao, linhas, editavel }: {
  regras: RegrasDePreco; urgencia: number | null; setUrgencia: (id: number | null) => void;
  instalacao: Componentes; setInstalacao: (c: Componentes) => void; linhas: { nome: string; valor: number }[]; editavel: boolean;
}) {
  const urgencias = regras.regras.filter((r) => r.tipo === 'urgencia');
  const equipamentos = regras.regras.filter((r) => r.tipo === 'instalacao_equipamento');
  const horarios = regras.regras.filter((r) => r.tipo === 'instalacao_horario');
  const viaja = regras.regras.some((r) => r.tipo === 'instalacao_diaria' || r.tipo === 'instalacao_hospedagem');
  const temInstalacao = regras.regras.some((r) => r.tipo.startsWith('instalacao_'));
  if (urgencias.length === 0 && !temInstalacao) return null;
  const campo = (chave: 'km' | 'pessoas' | 'horas' | 'altura_m' | 'dias_equipamento' | 'diarias' | 'noites', rotulo: string) => (
    <Stack gap={1}>
      <Label htmlFor={`ci-${chave}`} className="text-xs">{rotulo}</Label>
      <Input id={`ci-${chave}`} type="number" inputMode="decimal" min={0} step="0.1" disabled={!editavel} value={instalacao[chave] || ''} placeholder="0"
        onChange={(e) => setInstalacao({ ...instalacao, [chave]: Math.max(0, Number(e.target.value) || 0) })} />
    </Stack>
  );
  return (
    <Stack gap={3} data-contract="regras-orcamento" className="rounded-md border border-border p-3">
      {urgencias.length > 0 && (
        <Stack gap={1} className="max-w-xs">
          <Label htmlFor="cv-urgencia" className="text-xs">Prazo de entrega</Label>
          <Select value={urgencia === null ? 'normal' : String(urgencia)} disabled={!editavel} onValueChange={(v) => setUrgencia(v === 'normal' ? null : Number(v))}>
            <SelectTrigger id="cv-urgencia"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="normal">Normal</SelectItem>
              {urgencias.map((r) => <SelectItem key={r.id} value={String(r.id)}>{r.nome} {efeito(r)}</SelectItem>)}
            </SelectContent>
          </Select>
        </Stack>
      )}
      {temInstalacao && (
        <>
          <p className="text-xs font-medium text-muted-foreground">Instalação</p>
          <Grid cols={4} gap={3}>
            {campo('km', 'Km, ida e volta')}
            {campo('pessoas', 'Pessoas')}
            {campo('horas', 'Horas')}
            {campo('altura_m', 'Altura (m)')}
            {viaja && campo('diarias', 'Diárias por pessoa')}
            {viaja && campo('noites', 'Noites fora')}
            {instalacao.equipamentos.length > 0 && campo('dias_equipamento', 'Dias de equipamento')}
          </Grid>
          {equipamentos.length > 0 && (
            <Inline wrap gap={4}>
              {equipamentos.map((r) => (
                <Marcar key={r.id} id={`eq-${r.id}`} marcado={instalacao.equipamentos.includes(r.id)} travado={!editavel}
                  aoMudar={(v) => setInstalacao({ ...instalacao, equipamentos: v ? [...instalacao.equipamentos, r.id] : instalacao.equipamentos.filter((x) => x !== r.id) })}>
                  {r.nome} <span className="tabular-nums text-muted-foreground">{brl(r.valor)}</span>
                </Marcar>
              ))}
            </Inline>
          )}
          {horarios.length > 0 && (
            <Inline wrap gap={4}>
              {horarios.map((r) => (
                <Marcar key={r.id} id={`ho-${r.id}`} marcado={(instalacao.horarios ?? []).includes(r.id)} travado={!editavel}
                  aoMudar={(v) => setInstalacao({ ...instalacao, horarios: v ? [...(instalacao.horarios ?? []), r.id] : (instalacao.horarios ?? []).filter((x) => x !== r.id) })}>
                  {r.nome} <span className="tabular-nums text-muted-foreground">{efeito(r)} da mão de obra</span>
                </Marcar>
              ))}
            </Inline>
          )}
          {linhas.length > 0 && <p className="text-xs text-muted-foreground">{linhas.map((l) => `${l.nome} ${brl(l.valor)}`).join(' · ')}</p>}
        </>
      )}
    </Stack>
  );
}

/** Monta as peças de um modelo com a medida do trabalho. */
export function MontarModelo({ modelos, montar }: { modelos: Modelo[]; montar: (id: number, largura: number, altura: number, quantidade: number) => Promise<boolean> }) {
  const [id, setId] = useState('');
  const [l, setL] = useState('');
  const [a, setA] = useState('');
  const [q, setQ] = useState('1');
  const [indo, setIndo] = useState(false);
  const n = (v: string) => Number(v.replace(',', '.')) || 0;
  if (modelos.length === 0) return null;
  return (
    <Inline asChild wrap align="end" gap={2}>
      <form data-contract="montar-modelo" onSubmit={async (e) => { e.preventDefault(); setIndo(true); if (await montar(Number(id), n(l), n(a), Math.max(1, Math.floor(n(q))))) setId(''); setIndo(false); }}>
        <Stack gap={1} className="min-w-48">
          <Label htmlFor="mm-id" className="text-xs">Começar de um modelo</Label>
          <Select value={id} onValueChange={setId}>
            <SelectTrigger id="mm-id"><SelectValue placeholder="Escolha" /></SelectTrigger>
            <SelectContent>{modelos.map((m) => <SelectItem key={m.id} value={String(m.id)}>{m.nome}</SelectItem>)}</SelectContent>
          </Select>
        </Stack>
        {id !== '' && (
          <>
            <Stack gap={1}><Label htmlFor="mm-l" className="text-xs">Largura (m)</Label><Input id="mm-l" inputMode="decimal" className="w-24!" value={l} onChange={(e) => setL(e.target.value)} /></Stack>
            <Stack gap={1}><Label htmlFor="mm-a" className="text-xs">Altura (m)</Label><Input id="mm-a" inputMode="decimal" className="w-24!" value={a} onChange={(e) => setA(e.target.value)} /></Stack>
            <Stack gap={1}><Label htmlFor="mm-q" className="text-xs">Quantos</Label><Input id="mm-q" inputMode="numeric" className="w-20!" value={q} onChange={(e) => setQ(e.target.value)} /></Stack>
            <Button type="submit" variant="outline" disabled={indo || n(l) <= 0 || n(a) <= 0}>Montar as peças</Button>
          </>
        )}
      </form>
    </Inline>
  );
}
