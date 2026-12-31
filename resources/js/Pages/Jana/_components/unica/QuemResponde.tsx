// "Quem responde" em Ajustes da tela única (UC-JUNICA-84), na forma do protótipo jana-unica-page.jsx
// (seção `qrs`): uma linha por área, com o que ela traz e a escolha de quem responde à direita.
//
// A regra é do motor (ADR 0506, `ResponsaveisDoMotor`): a pessoa escolhida vê e decide as tarefas da área
// na conversa dela, e elas voltam para o dono se ficarem um dia sem resposta (ADR 0516). Pagamento, preço, margem e metas ficam
// sempre com o dono. Passar uma área para outra pessoa é do Jana Pro: sem ele, a escolha fica travada.

import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Inline } from '@/Components/layout';
import { corpoDaEscolha, resumoDeQuemResponde, VOCE, type QuemRespondeDados } from './resumoDeQuemResponde';

export default function QuemResponde({ dados }: { dados: QuemRespondeDados }) {
  const [salvando, setSalvando] = useState<string | null>(null);
  // Quem usa leitor de tela ouve que a escolha foi gravada; o Select sozinho não diz nada (WCAG 4.1.3).
  const [gravado, setGravado] = useState('');
  const erros = (usePage().props as { errors?: Record<string, string> }).errors ?? {};

  const escolher = (area: string, valor: string) => {
    const rotulo = dados.areas.find((a) => a.area === area)?.rotulo ?? area;
    const quem = valor === VOCE ? 'você' : (dados.equipe.find((p) => String(p.id) === valor)?.nome ?? '');
    setSalvando(area);
    setGravado('');
    router.post(
      '/forja/motor/responsaveis',
      corpoDaEscolha(area, valor),
      {
        preserveScroll: true,
        onSuccess: () => setGravado(`${rotulo} agora fica com ${quem}.`),
        onFinish: () => setSalvando(null),
      },
    );
  };

  return (
    <details data-contract="quem-responde" className="border-t border-border">
      <summary className="min-h-11 cursor-pointer py-2">
        <span className="block text-[length:var(--fs-4)] font-medium">Quem responde</span>
        <span className="block text-[length:var(--fs-3)] text-muted-foreground">{resumoDeQuemResponde(dados)}</span>
      </summary>
      <p className="pb-2 text-[length:var(--fs-3)] text-muted-foreground">
        A pessoa escolhida recebe as tarefas da área na Jana dela e decide. Elas saem da sua fila e voltam para você se ficarem sem resposta até o dia seguinte. Sua Jana mostra só o que é seu.
      </p>
      <ul className="divide-y divide-border pb-2">
        {dados.areas.map((a) => {
          const id = `quem-responde-${a.area}`;
          const valor = dados.pro && a.user_id !== null ? String(a.user_id) : VOCE;
          return (
            <li key={a.area} data-testid={`quem-responde-${a.area}`} aria-busy={salvando === a.area} className="py-2">
              <Inline justify="between" gap={3} wrap={false}>
                <label htmlFor={id} className="min-w-0 text-[length:var(--fs-4)]">
                  {a.rotulo}
                  <span className="block text-[length:var(--fs-3)] text-muted-foreground">{a.descricao}</span>
                </label>
                <Select value={valor} disabled={!dados.pro || salvando === a.area} onValueChange={(v) => escolher(a.area, v)}>
                  <SelectTrigger id={id} aria-label={`Quem responde por ${a.rotulo}`} className="w-36 shrink-0 text-[length:var(--fs-4)]">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SafeSelectItem value={VOCE}>Você</SafeSelectItem>
                    {dados.equipe.map((p) => (
                      <SafeSelectItem key={p.id} value={String(p.id)}>
                        {p.nome}
                      </SafeSelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </Inline>
            </li>
          );
        })}
        <li className="py-2">
          <Inline justify="between" gap={3} wrap={false}>
            <span className="min-w-0 text-[length:var(--fs-4)]">
              Pagamentos, preços, margem e metas
              <span className="block text-[length:var(--fs-3)] text-muted-foreground">E o que você mesmo pediu na conversa</span>
            </span>
            <span className="shrink-0 text-[length:var(--fs-4)] text-muted-foreground">Sempre com você</span>
          </Inline>
        </li>
      </ul>
      {!dados.pro && (
        <p data-testid="quem-responde-so-no-pro" className="pb-2 text-[length:var(--fs-3)]">
          <strong className="block font-medium">A equipe usar a Jana faz parte do Jana Pro</strong>
          <span className="text-muted-foreground">No seu plano, as tarefas de todas as áreas vêm para você.</span>
        </p>
      )}
      {/* Fica sempre montado, vazio: região viva que nasce junto com o texto não é anunciada. */}
      <p role="status" data-testid="quem-responde-gravado" className={gravado ? 'pb-2 text-[length:var(--fs-3)] text-muted-foreground' : undefined}>
        {gravado}
      </p>
      {erros.responsavel && (
        <p role="alert" className="pb-2 text-[length:var(--fs-3)] text-destructive">
          {erros.responsavel}
        </p>
      )}
    </details>
  );
}
