// Ajustes › Plano (UC-JUNICA-49; protótipo jana-tela-unica.html, `ajustes()` bloco `pla` e painel `pro()`).
// O plano vem do pacote da empresa (`jana_pro_module`, marcado no Superadmin), lido por `useJanaPro`;
// o uso do mês, das respostas da Jana gravadas nas conversas da empresa e dos trabalhos longos pedidos
// ao gerente (Forja, pelo contrato `TrabalhosLongosDoMes`); a franquia do Pro, da config
// do servidor (`copiloto.pro_franquia`), nunca escrita aqui. Sem "Testar 14 dias grátis" por enquanto
// ([W] 2026-12-16). O comparativo abre aqui mesmo, e "Agora não" volta.

import { useState, type ReactNode } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Skeleton } from '@/Components/ui/skeleton';
import useJanaPro from '../useJanaPro';

export type UsoDaIa = {
    respostas: number;
    trabalhosLongos: number;
    franquia: { respostas: number; trabalhosLongos: number };
};

const n = (v: number) => v.toLocaleString('pt-BR');

/** No seu plano × Jana Pro. Decisão [W] 2026-12-15: a básica vem em todo pacote, o Pro é por empresa. */
function linhas(trabalhosLongos?: number): [string, boolean][] {
    return [
        ['Conversa com os dados do seu negócio', true],
        ['Resumo da manhã e decisões do dia', true],
        ['Metas e caixa da semana', true],
        ['Escreve e manda cobrança, lembrete e recado', false],
        [
            trabalhosLongos === undefined
                ? 'Trabalhos longos'
                : `Trabalhos longos (${n(trabalhosLongos)} por mês)`,
            false,
        ],
        ['Equipe usando, cada um com sua permissão', false],
    ];
}

function SimNao({ sim }: { sim: boolean }) {
    return sim ? (
        <strong className="text-primary">Sim</strong>
    ) : (
        <span className="text-muted-foreground">Não</span>
    );
}

function Numero({ rotulo, children }: { rotulo: string; children: ReactNode }) {
    return (
        <span className="text-sm">
            <small className="block text-xs text-muted-foreground">{rotulo}</small>
            <b>{children}</b>
        </span>
    );
}

function Comparativo({ uso, onFechar }: { uso?: UsoDaIa; onFechar: () => void }) {
    return (
        <Stack gap={3} data-testid="jana-plano-comparativo">
            <p className="text-sm">
                No seu plano a Jana conversa, resume o dia e traz as decisões. No Pro ela também faz
                o trabalho por você.
            </p>
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead>
                        <tr className="text-left text-xs text-muted-foreground">
                            <th scope="col" className="py-1 font-normal">
                                <span className="sr-only">O que ela faz</span>
                            </th>
                            <th scope="col" className="py-1 font-normal">
                                No seu plano
                            </th>
                            <th scope="col" className="py-1 font-normal">
                                Jana Pro
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {linhas(uso?.franquia.trabalhosLongos).map(([nome, noPlano]) => (
                            <tr key={nome}>
                                <td className="py-2 pr-2">{nome}</td>
                                <td className="py-2">
                                    <SimNao sim={noPlano} />
                                </td>
                                <td className="py-2">
                                    <SimNao sim />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <Inline gap={6} wrap>
                <Numero rotulo="Por mês">Do seu pacote</Numero>
                <Numero rotulo="Para">a empresa toda</Numero>
                <Numero rotulo="Respostas da IA">
                    {uso ? n(uso.franquia.respostas) : <Skeleton className="h-4 w-12" />}
                </Numero>
            </Inline>
            <p className="text-xs text-muted-foreground">
                Seus dados ficam só na sua empresa. Ela nunca manda nada sem o seu sim.
            </p>
            <Inline gap={2}>
                <Button size="sm" variant="outline" onClick={onFechar}>
                    Agora não
                </Button>
            </Inline>
        </Stack>
    );
}

/** Uma linha de uso contra a franquia: "N de M", com barra. */
function UsoContraFranquia({
    titulo,
    detalhe,
    usado,
    franquia,
    testId,
}: {
    titulo: string;
    detalhe: string;
    usado: number;
    franquia: number;
    testId: string;
}) {
    const pct = Math.min(100, (usado / Math.max(1, franquia)) * 100);
    return (
        <li className="space-y-1 py-2">
            <Inline justify="between" gap={3}>
                <span>
                    {titulo}
                    <small className="block text-xs text-muted-foreground">{detalhe}</small>
                </span>
                <span className="text-sm tabular-nums" data-testid={testId}>
                    {n(usado)} de {n(franquia)}
                </span>
            </Inline>
            <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                <div className="h-full rounded-full bg-primary" style={{ width: `${pct}%` }} />
            </div>
        </li>
    );
}

function UsoNoPro({ uso }: { uso: UsoDaIa }) {
    return (
        <>
            <li className="py-2">
                Jana Pro
                <small className="block text-xs text-muted-foreground">
                    Por mês, para a empresa toda.
                </small>
            </li>
            <UsoContraFranquia
                titulo="Respostas da IA"
                detalhe="Na conversa com a Jana"
                usado={uso.respostas}
                franquia={uso.franquia.respostas}
                testId="jana-plano-respostas"
            />
            <UsoContraFranquia
                titulo="Trabalhos longos"
                detalhe="Levantamentos, relatórios e listas"
                usado={uso.trabalhosLongos}
                franquia={uso.franquia.trabalhosLongos}
                testId="jana-plano-trabalhos-longos"
            />
        </>
    );
}

function UsoNoPlano({ uso }: { uso: UsoDaIa }) {
    return (
        <>
            <Inline asChild justify="between" gap={3}>
                <li className="py-2">
                    <span>
                        Respostas da IA neste mês
                        <small className="block text-xs text-muted-foreground">
                            Na conversa com a Jana, para a empresa toda
                        </small>
                    </span>
                    <span className="text-sm tabular-nums" data-testid="jana-plano-respostas">
                        {n(uso.respostas)}
                    </span>
                </li>
            </Inline>
            <Inline asChild justify="between" gap={3}>
                <li className="py-2">
                    <span>
                        Conversa, resumo da manhã, decisões e metas
                        <small className="block text-xs text-muted-foreground">
                            Incluídos no seu plano do oimpresso
                        </small>
                    </span>
                    <span className="text-xs text-muted-foreground">Incluído</span>
                </li>
            </Inline>
            {linhas()
                .filter(([, noPlano]) => !noPlano)
                .map(([nome]) => (
                    <Inline asChild justify="between" gap={3} key={nome}>
                        <li className="py-2">
                            <span>{nome}</span>
                            <span className="text-xs text-muted-foreground">Jana Pro</span>
                        </li>
                    </Inline>
                ))}
        </>
    );
}

export default function PlanoDaJana({ uso }: { uso?: UsoDaIa }) {
    const pro = useJanaPro();
    const [comparando, setComparando] = useState(false);

    return (
        <Card className="mt-4" data-contract="jana-plano">
            <CardHeader className="pb-2">
                <CardTitle className="text-base">Plano</CardTitle>
                <p className="text-xs text-muted-foreground">
                    {pro ? 'Jana Pro' : 'Jana no seu plano'}
                </p>
            </CardHeader>
            <CardContent>
                {comparando ? (
                    <Comparativo uso={uso} onFechar={() => setComparando(false)} />
                ) : (
                    <Stack gap={3}>
                        {uso === undefined ? (
                            <Skeleton className="h-16 w-full" />
                        ) : (
                            <ul className="divide-y divide-border text-sm">
                                {pro ? <UsoNoPro uso={uso} /> : <UsoNoPlano uso={uso} />}
                            </ul>
                        )}
                        {!pro && (
                            <Inline gap={2}>
                                <Button size="sm" onClick={() => setComparando(true)}>
                                    Conhecer o Jana Pro
                                </Button>
                            </Inline>
                        )}
                    </Stack>
                )}
            </CardContent>
        </Card>
    );
}
