/**
 * Material da OS (US-COMVIS-085 e 086): o que está guardado para ela e o metro real que saiu da bobina. Cada cartão só existe
 * com a função ligada; a conta e a recusa são da API.
 */
import { useRef, useState, type FormEvent } from 'react';
import { Lock, Ruler } from 'lucide-react';

import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Grid, Inline, Stack } from '@/Components/layout';
import { novaChaveDeEnvio } from '@/Lib/chave-de-envio';
import { parseDecimalPtBR } from '@/Lib/numberPtBR';
import { Cartao } from './DiaADiaDaOs';
import type { Agir, Enviar, Mudancas } from './MudancasDaOs';

const API = '/comunicacao-visual/api';
const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const num = (n: number) => n.toLocaleString('pt-BR', { maximumFractionDigits: 3 });
/** Vazio segue vazio: a API decide. Três casas, como o servidor grava. */
const metros = (v: string) => (v.trim() === '' ? null : Math.round(parseDecimalPtBR(v) * 1000) / 1000);
interface Bloco { osId: number; m: Mudancas; ocupado: boolean; agir: Agir; enviar: Enviar }

export function MaterialGuardado({ osId, m, podeMudar, ocupado, agir, enviar }: Bloco & { podeMudar: boolean }) {
  const lista = m.reserva ?? [];
  if (lista.length === 0) return null;
  const guardou = lista.some((x) => x.reservou);
  return (
    <Cartao contrato="material-guardado" icone={<Lock className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Material guardado para esta OS">
      <ul className="divide-y divide-border text-sm">
        {lista.map((x) => (
          <li key={x.product_id} className="py-2">
            <Inline wrap gap={2}>
              <span className="font-medium">{x.material}</span>
              <span className="tabular-nums text-muted-foreground">precisa de {num(x.precisa)} m² · guardado {num(x.guardado)} m²</span>
              {x.falta > 0 ? <Badge variant="warning">Faltam {num(x.falta)} m²</Badge> : <Badge variant={x.reservou ? 'success' : 'neutral'}>{x.reservou ? 'Garantido' : 'Ainda não guardado'}</Badge>}
            </Inline>
          </li>
        ))}
      </ul>
      {guardou && lista.some((x) => x.falta > 0) && <p className="text-xs text-muted-foreground">O que falta já aparece para quem compra.</p>}
      {podeMudar && (
        <div>
          {guardou
            ? <Button type="button" size="sm" variant="ghost" disabled={ocupado} title="Quem reservou depois passa na frente" onClick={() => agir(() => enviar(`${API}/os/${osId}/passar-a-vez`, {}))}>Passar a vez</Button>
            : <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => agir(() => enviar(`${API}/os/${osId}/reservar-material`, {}))}>Guardar o material</Button>}
        </div>
      )}
    </Cartao>
  );
}

const VAZIO = { metros: '', perdidos: '', motivo: '', lote: '', sobra: '', onde: '', guardar: false, soEsta: false, falta: false };

/** Previsto, real e diferença; e o formulário de quem acabou de imprimir. */
export function MetroDaBobina({ osId, m, podeConfirmar, podeDesfazer, ocupado, agir, enviar }: Bloco & { podeConfirmar: boolean; podeDesfazer: boolean }) {
  const b = m.bobina;
  const [aberto, setAberto] = useState<number | null>(null);
  if (!b || (b.confirmar.length === 0 && b.usos.length === 0)) return null;
  return (
    <Cartao contrato="metro-da-bobina" icone={<Ruler className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Metro da bobina">
      {b.usos.length > 0 && (
        <ul className="divide-y divide-border text-sm">
          {b.usos.map((u) => (
            <li key={u.id} className="py-2">
              <Inline wrap gap={2}>
                <span className="font-medium">{u.material}</span>
                <span className="tabular-nums">previsto {num(u.previsto_m)} m · real {num(u.real_m)} m</span>
                <Badge variant={u.diferenca_m > 0 ? 'warning' : 'success'}>
                  {u.diferenca_m === 0 ? 'Igual ao previsto' : `${num(Math.abs(u.diferenca_m))} m a ${u.diferenca_m > 0 ? 'mais' : 'menos'}${u.diferenca_pct === null ? '' : ` (${num(Math.abs(u.diferenca_pct))}%)`}`}
                </Badge>
                {u.custo !== null && <span className="ml-auto tabular-nums text-muted-foreground">{brl(u.custo)}</span>}
                {podeDesfazer && u.pode_desfazer && <Button type="button" size="sm" variant="ghost" className={u.custo === null ? 'ml-auto' : undefined} disabled={ocupado} onClick={() => agir(() => enviar(`${API}/metro-da-bobina/${u.id}/desfazer`, {}))}>Desfazer</Button>}
              </Inline>
              <p className="text-xs tabular-nums text-muted-foreground">
                {[
                  `${num(u.m2)} m² do estoque`,
                  u.juntas > 1 && `parte de ${num(u.impressao_m)} m divididos entre ${u.juntas} OS`,
                  u.perdidos_m > 0 && `${num(u.perdidos_m)} m perdidos: ${u.motivo}`,
                  u.lote && `bobina ${u.lote}`,
                  u.sobra_m !== null && `sobraram ${num(u.sobra_m)} m${u.sobra_esperada_m !== null && u.sobra_esperada_m !== u.sobra_m ? ` (pela conta seriam ${num(u.sobra_esperada_m)} m)` : ''}`,
                ].filter(Boolean).join(' · ')}
              </p>
            </li>
          ))}
        </ul>
      )}
      {b.confirmar.map((c) => (aberto === c.material_id && podeConfirmar
        ? <Confirmar key={c.material_id} osId={osId} c={c} motivos={b.motivos} guardaSobra={b.guarda_sobra} ocupado={ocupado} agir={agir} enviar={enviar} fechar={() => setAberto(null)} />
        : (
          <Inline wrap gap={2} key={c.material_id}>
            <span className="text-sm tabular-nums">{c.material}: previsto {num(c.previsto_m)} m na bobina de {num(c.largura_m)} m{c.os.length > 1 && `, com ${c.os.filter((o) => o.id !== osId).map((o) => o.numero).join(', ')}`}</span>
            {podeConfirmar && <Button type="button" size="sm" variant="outline" className="ml-auto" onClick={() => setAberto(c.material_id)}>Confirmar os metros</Button>}
          </Inline>
        )))}
    </Cartao>
  );
}

function Confirmar({ osId, c, motivos, guardaSobra, ocupado, agir, enviar, fechar }: {
  osId: number; c: NonNullable<Mudancas['bobina']>['confirmar'][number]; motivos: string[]; guardaSobra: boolean; ocupado: boolean; agir: Agir; enviar: Enviar; fechar: () => void;
}) {
  const [f, setF] = useState(VAZIO);
  const chave = useRef(novaChaveDeEnvio());
  const usados = metros(f.metros) ?? 0;
  const perdidos = metros(f.perdidos) ?? 0;
  const previsto = f.soEsta ? c.previsto_so_esta_m : c.previsto_m;
  const dif = Math.round((usados - previsto) * 1000) / 1000;
  const id = (campo: string) => `mb-${c.material_id}-${campo}`;
  function gravar(e: FormEvent) {
    e.preventDefault();
    agir(async () => {
      await enviar(`${API}/os/${osId}/metro-da-bobina`, {
        material_id: c.material_id, metros: usados, perdidos: metros(f.perdidos), motivo: perdidos > 0 ? f.motivo : null, lote: f.lote || null,
        sobra: metros(f.sobra), guardar_sobra: f.guardar, onde: f.onde || null, so_esta: f.soEsta, falta_imprimir: f.falta, chave: chave.current,
      });
      fechar();
    });
  }
  return (
    <Stack asChild gap={3}>
      <form onSubmit={gravar} className="rounded-lg border bg-muted/30 p-4">
        <p className="text-sm tabular-nums">
          {c.material}, bobina de {num(c.largura_m)} m. Previsto {num(previsto)} m
          {usados > 0 && <span className="text-muted-foreground"> · {dif === 0 ? 'igual ao previsto' : `${num(Math.abs(dif))} m a ${dif > 0 ? 'mais' : 'menos'}`} · saem {num(Math.round(usados * c.largura_m * 1000) / 1000)} m²</span>}
        </p>
        <Grid cols={4} gap={3}>
          <Stack gap={1}><Label htmlFor={id('m')}>Metros que saíram</Label><Input id={id('m')} inputMode="decimal" value={f.metros} onChange={(e) => setF({ ...f, metros: e.target.value })} /></Stack>
          <Stack gap={1}><Label htmlFor={id('p')}>Desses, perdidos</Label><Input id={id('p')} inputMode="decimal" value={f.perdidos} onChange={(e) => setF({ ...f, perdidos: e.target.value })} /></Stack>
          <Stack gap={1}><Label htmlFor={id('s')}>Sobrou na bobina (m)</Label><Input id={id('s')} inputMode="decimal" value={f.sobra} onChange={(e) => setF({ ...f, sobra: e.target.value })} /></Stack>
          <Stack gap={1}><Label htmlFor={id('l')}>Lote da bobina</Label><Input id={id('l')} maxLength={60} value={f.lote} onChange={(e) => setF({ ...f, lote: e.target.value })} /></Stack>
        </Grid>
        {perdidos > 0 && (
          <Stack gap={1}>
            <Label htmlFor={id('q')}>Por que perdeu</Label>
            <Select value={f.motivo} onValueChange={(motivo) => setF({ ...f, motivo })}>
              <SelectTrigger id={id('q')} className="w-64"><SelectValue placeholder="Escolha o motivo" /></SelectTrigger>
              <SelectContent>{motivos.map((x) => <SelectItem key={x} value={x}>{x}</SelectItem>)}</SelectContent>
            </Select>
          </Stack>
        )}
        <Stack gap={2}>
          <Marcar id={id('f')} valor={f.falta} mudar={(falta) => setF({ ...f, falta })}>Ainda falta imprimir parte</Marcar>
          {c.os.length > 1 && <Marcar id={id('e')} valor={f.soEsta} mudar={(soEsta) => setF({ ...f, soEsta })}>Imprimi só esta OS, sem juntar com as outras</Marcar>}
          {guardaSobra && (metros(f.sobra) ?? 0) > 0 && <Marcar id={id('g')} valor={f.guardar} mudar={(guardar) => setF({ ...f, guardar })}>Guardar a sobra nos retalhos</Marcar>}
          {f.guardar && guardaSobra && <Input aria-label="Onde fica a sobra" placeholder="Onde fica" className="w-64" maxLength={40} value={f.onde} onChange={(e) => setF({ ...f, onde: e.target.value })} />}
        </Stack>
        <Inline gap={2}>
          <Button type="submit" size="sm" disabled={ocupado || !(usados > 0) || (perdidos > 0 && f.motivo === '')}>Confirmar</Button>
          <Button type="button" size="sm" variant="ghost" onClick={fechar}>Voltar</Button>
        </Inline>
      </form>
    </Stack>
  );
}

function Marcar({ id, valor, mudar, children }: { id: string; valor: boolean; mudar: (v: boolean) => void; children: string }) {
  return (
    <Inline gap={2}>
      <Checkbox id={id} checked={valor} onCheckedChange={(v) => mudar(v === true)} />
      <Label htmlFor={id} className="font-normal">{children}</Label>
    </Inline>
  );
}
