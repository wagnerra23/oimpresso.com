import { useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Switch } from '@/Components/ui/switch';
import { pedir } from '@/Lib/pedir';

export interface Regra {
  chave: string;
  efeito: string;
  valor: boolean | number | null;
  campo: { rotulo: string; tipo: 'numero' | 'data'; obrigatorio: boolean } | null;
  motivo: string | null;
  aviso: string | null;
}
export interface EmpresaComRegras { id: number; nome: string; regras: Regra[]; mudou_em: string | null }

const semAcento = (t: string) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
/** 20261225 vira 2026-12-25, que é o que o campo de data entende. */
const paraCampo = (r: Regra) => (typeof r.valor !== 'number' ? '' : r.campo?.tipo === 'data' ? String(r.valor).replace(/^(\d{4})(\d{2})(\d{2})$/, '$1-$2-$3') : String(r.valor));

function Linha({ regra, empresa, mudando, mudar }: { regra: Regra; empresa: number; mudando: boolean; mudar: (r: Regra, ligar: boolean, valor?: string) => void }) {
  const [valor, setValor] = useState(paraCampo(regra));
  const id = `r-${empresa}-${regra.chave}`;
  const ligada = regra.valor !== null;
  const travada = !ligada && regra.motivo !== null;

  return (
    <Inline asChild align="start" justify="between" gap={4}>
      <li className="py-3">
        <Stack gap={1} className="min-w-0 flex-1">
          <label htmlFor={id} className="text-sm font-medium text-foreground">{regra.efeito}</label>
          {!ligada && regra.motivo && <span className="text-sm text-warning-fg">{regra.motivo}</span>}
          {regra.aviso && <span className="text-sm text-muted-foreground">{regra.aviso}</span>}
          {regra.campo && (
            <Inline gap={2} align="center" wrap>
              <label htmlFor={`${id}-valor`} className="text-sm text-muted-foreground">{regra.campo.rotulo}</label>
              <Input id={`${id}-valor`} type={regra.campo.tipo === 'data' ? 'date' : 'number'} min={0} value={valor} disabled={mudando} onChange={(e) => setValor(e.target.value)} className="h-9 w-40" />
              {ligada && valor !== paraCampo(regra) && <Button size="sm" variant="outline" disabled={mudando || valor === ''} onClick={() => mudar(regra, true, valor)}>Gravar</Button>}
            </Inline>
          )}
        </Stack>
        <Switch id={id} checked={ligada} disabled={mudando || travada || (!ligada && !!regra.campo?.obrigatorio && valor === '')} onCheckedChange={(v) => mudar(regra, v, valor)} />
      </li>
    </Inline>
  );
}

/** Uma empresa: as regras ligadas primeiro, e um campo para achar as outras. */
export default function RegrasDaEmpresa({ inicial }: { inicial: EmpresaComRegras }) {
  const [empresa, setEmpresa] = useState(inicial);
  const [filtro, setFiltro] = useState('');
  const [mudando, setMudando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);

  const ligadas = empresa.regras.filter((r) => r.valor !== null).length;
  const mostrar = empresa.regras.filter((r) => semAcento(`${r.efeito} ${r.chave}`).includes(semAcento(filtro.trim())));

  async function mudar(regra: Regra, ligar: boolean, valor = '') {
    setMudando(true);
    setErro(null);
    try {
      const numero = valor.replace(/\D/g, '');
      setEmpresa((await pedir<{ empresa: EmpresaComRegras }>(`/suprimentos/regras/${empresa.id}`, { regra: regra.chave, ligar, ...(ligar && regra.campo && numero !== '' ? { valor: Number(numero) } : {}) })).empresa);
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Não foi possível concluir.');
    } finally {
      setMudando(false);
    }
  }

  return (
    <Card className="py-0" data-testid={`empresa-${empresa.id}`}>
      <CardContent className="p-5">
        <Stack gap={3}>
          <Inline gap={3} align="center" justify="between" wrap>
            <Stack gap={1} className="min-w-0">
              <Inline gap={2} align="center" wrap>
                <h2 className="text-base font-medium text-foreground">{empresa.nome}</h2>
                <Badge variant={ligadas ? 'default' : 'secondary'}>{ligadas ? `${ligadas} de ${empresa.regras.length} ligadas` : 'Tudo desligado'}</Badge>
              </Inline>
              <p className="text-sm text-muted-foreground">Empresa {empresa.id}{empresa.mudou_em ? ` · última mudança em ${empresa.mudou_em.slice(0, 10).split('-').reverse().join('/')}` : ''}</p>
            </Stack>
            <Input value={filtro} onChange={(e) => setFiltro(e.target.value)} aria-label={`Achar uma regra em ${empresa.nome}`} placeholder="Achar uma regra" className="max-w-56" />
          </Inline>
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          {mostrar.length === 0 && <p className="text-sm text-muted-foreground">Nenhuma regra com esse nome.</p>}
          <ul className="divide-y divide-border border-t border-border">
            {[...mostrar].sort((a, b) => Number(b.valor !== null) - Number(a.valor !== null)).map((r) => (
              <Linha key={`${r.chave}-${String(r.valor)}`} regra={r} empresa={empresa.id} mudando={mudando} mudar={mudar} />
            ))}
          </ul>
        </Stack>
      </CardContent>
    </Card>
  );
}
