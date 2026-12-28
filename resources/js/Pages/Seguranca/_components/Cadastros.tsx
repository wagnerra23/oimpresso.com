// O que foi excluído e dá para trazer de volta; e, com a regra ligada, quem abriu cada cadastro.
import { fmtDataHoraBr } from '@/Lib/datetime-br';
import { Button } from '@/Components/ui/button';
import { Inline, Stack } from '@/Components/layout';
import { type Agir, type Excluido, type Leitura } from './tipos';

export function Cadastros({ excluidos, leituras, auditando, agir }: { excluidos: Excluido[]; leituras: Leitura[]; auditando: boolean; agir: Agir }) {
  return (
    <Stack gap={5} data-contract="seguranca-cadastros">
      <section className="space-y-3">
        <div><h2 className="text-sm font-semibold text-foreground">Excluídos nos últimos 90 dias</h2>
          <p className="text-xs text-muted-foreground">Usuário volta sem entrar no sistema, para você conferir a função antes. Venda volta como rascunho e compra como pendente: estoque e pagamento só mudam quando você confirmar lá. Produto não fica aqui.</p></div>
        {excluidos.length ? (
          <ul className="divide-y divide-border">
            {excluidos.map((x) => (
              <Inline asChild key={`${x.tipo}-${x.id}`} wrap justify="between" gap={3} className="py-2 text-sm"><li>
                <span><span className="font-medium">{x.nome || 'Sem nome'}</span> <span className="text-muted-foreground">{x.rotulo}</span>
                  <span className="block text-xs text-muted-foreground">{fmtDataHoraBr(x.quando)}{x.quem ? `, por ${x.quem}` : ''}</span></span>
                <Button size="sm" variant="outline" onClick={() => void agir('/seguranca/excluidos', 'POST', { tipo: x.tipo, id: x.id }, ['excluidos', 'pessoas'])}>Trazer de volta</Button>
              </li></Inline>
            ))}
          </ul>
        ) : <p className="text-sm text-muted-foreground">Nada excluído no período.</p>}
      </section>

      <section className="space-y-3 border-t border-border pt-5">
        <div><h2 className="text-sm font-semibold text-foreground">Quem abriu cadastro</h2>
          <p className="text-xs text-muted-foreground">{auditando ? 'As últimas 100 vezes que alguém abriu um cliente, um usuário ou uma folha.' : 'Para registrar, ligue “Registrar quem abriu cadastro” em Regras.'}</p></div>
        {leituras.length ? (
          <ul className="divide-y divide-border">
            {leituras.map((l) => <Inline asChild key={l.id} wrap justify="between" gap={3} className="py-2 text-sm"><li><span><b>{l.quem}</b> abriu {l.nome} <span className="text-muted-foreground">({l.o_que.toLowerCase()})</span></span><span className="text-muted-foreground">{fmtDataHoraBr(l.quando)}</span></li></Inline>)}
          </ul>
        ) : auditando ? <p className="text-sm text-muted-foreground">Nada registrado ainda.</p> : null}
      </section>
    </Stack>
  );
}
