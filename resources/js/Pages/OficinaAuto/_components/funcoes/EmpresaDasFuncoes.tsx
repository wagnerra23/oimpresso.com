import { useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Switch } from '@/Components/ui/switch';
import { pedir } from '../recursos/api';
import type { Recurso } from '../recursos/tipos';

export interface Funcao { chave: Recurso; efeito: string; ligada: boolean; motivo: string | null }
export interface Empresa { id: number; nome: string; pacote: boolean; pessoas: number; os_abertas: number; funcoes: Funcao[]; mudou_em: string | null }

const NOMES: Record<Recurso, string> = {
  controle: 'Controle da OS', venda: 'Venda com as peças', orcamento: 'Orçamento', pecas: 'Peças', entrega: 'Entrega', garantia: 'Garantia',
  equipe: 'Equipe', cobranca: 'Seguradora e etapas', frota: 'Frota', unidades: 'Unidades', acompanhamento: 'Acompanhamento do cliente',
  automacao: 'Automação', ia: 'Assistente de IA', casco_fornecedor: 'Casco com o fornecedor',
};
const conta = (n: number, um: string, varios: string) => `${n} ${n === 1 ? um : varios}`;

/** Uma empresa: liga de uma vez o que não trava nada, ou escolhe função por função. */
export default function EmpresaDasFuncoes({ inicial }: { inicial: Empresa }) {
  const [empresa, setEmpresa] = useState(inicial);
  const [aberta, setAberta] = useState(false);
  const [mudando, setMudando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);

  const ligadas = empresa.funcoes.filter((f) => f.ligada);
  const podem = empresa.funcoes.filter((f) => !f.ligada && !f.motivo);
  const presas = empresa.funcoes.filter((f) => !f.ligada && f.motivo);

  async function mudar(corpo: { ligar?: string[]; desligar?: string[] }) {
    setMudando(true);
    setErro(null);
    try {
      setEmpresa((await pedir<{ empresa: Empresa }>(`funcoes/${empresa.id}`, 'PUT', corpo)).empresa);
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
          <Inline gap={3} align="start" justify="between" wrap>
            <Stack gap={1} className="min-w-0">
              <Inline gap={2} align="center" wrap>
                <h2 className="text-base font-medium text-foreground">{empresa.nome}</h2>
                <Badge variant={ligadas.length ? 'default' : 'secondary'}>{ligadas.length ? `${ligadas.length} de ${empresa.funcoes.length} ligadas` : 'Tudo desligado'}</Badge>
              </Inline>
              <p className="text-sm text-muted-foreground">
                Empresa {empresa.id} · {conta(empresa.pessoas, 'pessoa', 'pessoas')} · {conta(empresa.os_abertas, 'OS em andamento', 'OS em andamento')}
              </p>
            </Stack>
            <Inline gap={2} wrap>
              {podem.length > 0 && (
                <Button size="sm" disabled={mudando} onClick={() => mudar({ ligar: podem.map((f) => f.chave) })}>
                  {podem.length === 1 ? 'Ligar a que pode' : `Ligar as ${podem.length} que podem`}
                </Button>
              )}
              {ligadas.length > 0 && <Button size="sm" variant="outline" disabled={mudando} onClick={() => mudar({ desligar: ligadas.map((f) => f.chave) })}>Desligar todas</Button>}
              <Button size="sm" variant="ghost" aria-expanded={aberta} onClick={() => setAberta(!aberta)}>{aberta ? 'Fechar' : 'Escolher uma a uma'}</Button>
            </Inline>
          </Inline>
          {!empresa.pacote && <p className="text-sm text-warning-fg">Sem o pacote da oficina: as telas da oficina não abrem nesta empresa, mesmo com as funções ligadas.</p>}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          {!aberta && presas.length > 0 && (
            <Stack gap={1}>
              <p className="text-sm font-medium text-foreground">Ficam desligadas por enquanto</p>
              <ul className="text-sm text-muted-foreground">
                {presas.map((f) => <li key={f.chave}><span className="text-foreground">{NOMES[f.chave]}:</span> {f.motivo}</li>)}
              </ul>
            </Stack>
          )}
          {aberta && (
            <ul className="divide-y divide-border border-t border-border">
              {empresa.funcoes.map((f) => (
                <Inline asChild key={f.chave} align="start" justify="between" gap={4}>
                  <li className="py-3">
                    <Stack gap={1} className="min-w-0 flex-1">
                      <label htmlFor={`f-${empresa.id}-${f.chave}`} className="text-sm font-medium text-foreground">{NOMES[f.chave]}</label>
                      <span className="text-sm text-muted-foreground">{f.efeito}</span>
                      {f.motivo && !f.ligada && <span className="text-sm text-warning-fg">{f.motivo}</span>}
                    </Stack>
                    <Switch id={`f-${empresa.id}-${f.chave}`} checked={f.ligada} disabled={mudando || (!f.ligada && f.motivo !== null)}
                      onCheckedChange={(v) => mudar(v ? { ligar: [f.chave] } : { desligar: [f.chave] })} />
                  </li>
                </Inline>
              ))}
            </ul>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}
