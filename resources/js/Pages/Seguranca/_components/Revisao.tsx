// Revisão de acessos: uma decisão por pessoa, fechamento assinado; tarefas que convém separar; o que sobra em cada função.
import { fmtDataBr, fmtDataHoraBr } from '@/Lib/datetime-br';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { type ReactNode } from 'react';
import { type Agir, type Decisao, type Governanca } from './tipos';

const DECISOES: [Decisao, string][] = [['manter', 'Manter'], ['mudar', 'Mudar a função'], ['retirar', 'Tirar o acesso']];

function Parte({ titulo, ajuda, children }: { titulo: string; ajuda: string; children: ReactNode }) {
  return (
    <section className="space-y-3 border-b border-border pb-5 last:border-0 last:pb-0">
      <div><h2 className="text-sm font-semibold text-foreground">{titulo}</h2><p className="text-xs text-muted-foreground">{ajuda}</p></div>
      {children}
    </section>
  );
}

export function Revisao({ dados, agir }: { dados: Governanca; agir: Agir }) {
  const { aberta, fechadas, vencida } = dados.revisao;
  const faltam = aberta?.itens.filter((i) => !i.decisao).length ?? 0;
  const muda = ['governanca'];

  return (
    <Stack gap={5} data-contract="seguranca-revisao">
      <Parte titulo="Revisão de acessos" ajuda="De tempos em tempos, confirme quem continua precisando entrar. A revisão fechada guarda quem decidiu, quando, e não muda mais.">
        {aberta ? (
          <Stack gap={3}>
            <ul className="divide-y divide-border">
              {aberta.itens.map((i) => (
                <Inline asChild key={i.id} wrap justify="between" gap={3} className="py-2.5 text-sm"><li>
                  <span><span className="font-medium">{i.nome}</span> <span className="text-muted-foreground">{i.funcoes || 'Sem função'}</span>
                    <span className="block text-xs text-muted-foreground">{i.ultima ? `Entrou em ${fmtDataHoraBr(i.ultima)}` : 'Sem entrada registrada'}</span></span>
                  <Inline gap={1} role="group" aria-label={`Decisão sobre ${i.nome}`}>
                    {DECISOES.map(([d, t]) => (
                      <Button key={d} size="sm" variant={i.decisao === d ? 'default' : 'outline'} aria-pressed={i.decisao === d}
                        onClick={() => void agir(`/seguranca/revisoes/${aberta.id}`, 'PUT', { pessoa: i.id, decisao: d }, muda)}>{t}</Button>
                    ))}
                  </Inline>
                </li></Inline>
              ))}
            </ul>
            <Inline gap={3}>
              <Button disabled={faltam > 0} onClick={() => { if (window.confirm('Fechar e assinar esta revisão? Depois de fechada ela não muda.')) void agir(`/seguranca/revisoes/${aberta.id}/fechar`, 'POST', {}, muda); }}>Fechar e assinar</Button>
              <span className="text-sm text-muted-foreground">{faltam === 0 ? 'Tudo decidido. O que é para mudar ou tirar, faça em Usuários.' : `Faltam ${faltam} de ${aberta.itens.length}.`}</span>
            </Inline>
          </Stack>
        ) : (
          <Inline gap={3}>
            <Button onClick={() => void agir('/seguranca/revisoes', 'POST', {}, muda)}>Começar revisão</Button>
            {vencida ? <span className="text-sm text-muted-foreground">{fechadas.length ? 'A última tem mais de 6 meses.' : 'Esta empresa ainda não fez nenhuma.'}</span> : null}
          </Inline>
        )}
        {fechadas.length ? (
          <ul className="divide-y divide-border" aria-label="Revisões fechadas">
            {fechadas.map((f) => (
              <Inline asChild key={f.id} wrap justify="between" gap={3} className="py-2 text-sm"><li>
                <span>{fmtDataHoraBr(f.quando)}, por <b>{f.quem}</b> <span className="text-muted-foreground">({f.pessoas} {f.pessoas === 1 ? 'pessoa' : 'pessoas'})</span></span>
                <Inline gap={2}><Badge variant={f.integra ? 'secondary' : 'destructive'}>{f.integra ? 'Assinatura confere' : 'Mudou depois de fechada'}</Badge>
                  <Button asChild size="sm" variant="outline"><a href={`/seguranca/revisoes/${f.id}.csv`}>Baixar</a></Button></Inline>
              </li></Inline>
            ))}
          </ul>
        ) : null}
      </Parte>

      <Parte titulo="Tarefas que convém separar" ajuda="Quando a mesma pessoa faz e confere, um erro ou um desvio passa sem ninguém ver. Administrador não entra na lista.">
        {dados.conflitos.length ? (
          <ul className="divide-y divide-border">
            {dados.conflitos.map((c) => <li key={c.id} className="py-2 text-sm"><span className="font-medium">{c.pessoa}</span> <span className="text-muted-foreground">{c.funcoes}</span><span className="block">{c.riscos.join(' · ')}</span></li>)}
          </ul>
        ) : <p className="text-sm text-muted-foreground">Ninguém acumula tarefas que convém separar.</p>}
      </Parte>

      <Parte titulo="Função mais enxuta" ajuda="Áreas liberadas na função que ninguém dela usou nos últimos 60 dias.">
        {!dados.uso.pronto ? <p className="text-sm text-muted-foreground">{dados.uso.desde ? `O uso começou a ser contado em ${fmtDataBr(dados.uso.desde)}. A sugestão aparece depois de 30 dias.` : 'Ligue Contar o uso por área, em Regras. A sugestão aparece depois de 30 dias.'}</p>
          : dados.uso.funcoes.length ? (
            <ul className="divide-y divide-border">
              {dados.uso.funcoes.map((f) => <li key={f.id} className="py-2 text-sm"><a className="font-medium underline underline-offset-4" href={`/roles?funcao=${f.id}`}>{f.nome}</a> <span className="text-muted-foreground">({f.pessoas} {f.pessoas === 1 ? 'pessoa' : 'pessoas'})</span><span className="block">Sem uso: {f.sobra.map((s) => s.area).join(', ')}</span></li>)}
            </ul>
          ) : <EmptyState title="Nada sobrando" description="Todas as áreas liberadas foram usadas por alguém." />}
      </Parte>
    </Stack>
  );
}
