// @memcofre
//   tela: /fisio/questionarios
//   module: Fisio
//   stories: US-FISIO-011 (UC-FQC-01..03)
//   permissao: fisio.access (só leitura)
//
// Catálogo dos questionários clínicos (fonte: prototipo-ui/cowork/Wagner/prototipos/fisio/Questionarios.dc.html).
// Mostra o que está liberado, o que é só de teste (fibromialgia) e o que está bloqueado por licença,
// com a referência da versão brasileira e se o texto já foi conferido pela responsável técnica.
// Nada aqui pontua nem interpreta: o número é calculado no servidor e quem decide é o profissional
// (ADR 0437 §5). Aplicar ou pedir ao paciente acontece na ficha, aba Avaliação.
import AppShellV2 from '@/Layouts/AppShellV2';
import type { ReactNode } from 'react';
import FisioAreaHeader from '../_components/FisioAreaHeader';
import { Badge } from '@/Components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';

interface Referencia { tipo: 'original' | 'brasileira'; citacao: string; doi: string | null }
interface InstrumentoCatalogo {
  codigo: string;
  nome: string;
  regiao: string;
  pontuacao: string;
  faixa_escore: [number, number] | null;
  direcao: string | null;
  versao: string | null;
  texto_pendente: boolean;
  pronto_para_paciente: boolean;
  grupo: 'livre' | 'fibromialgia';
  liberado: boolean;
  licenca: string | null;
  conferido: { por: string; em: string | null } | null;
  referencias: Referencia[];
}
interface Props {
  instrumentos: InstrumentoCatalogo[];
  bloqueados: string[];
}

const NOME_BLOQUEADO: Record<string, string> = {
  odi: 'Oswestry (ODI) — coluna lombar',
  ndi: 'NDI — coluna cervical',
  koos: 'KOOS — joelho',
  quickdash: 'QuickDASH — membro superior',
  dash: 'DASH — membro superior',
  womac: 'WOMAC — quadril e joelho',
};

function SituacaoTexto({ i }: { i: InstrumentoCatalogo }) {
  if (i.pronto_para_paciente) return <Badge className="bg-success-soft font-mono text-[11px] font-normal text-success-fg hover:bg-success-soft">conferido · vai pelo link</Badge>;
  if (!i.texto_pendente) return <Badge variant="secondary" className="font-mono text-[11px] font-normal">conferido</Badge>;
  return <Badge variant="outline" className="font-mono text-[11px] font-normal text-muted-foreground">texto a conferir</Badge>;
}

function Linha({ i }: { i: InstrumentoCatalogo }) {
  const br = i.referencias.find((r) => r.tipo === 'brasileira');
  const [titulo, ...resto] = i.nome.split(' — ');
  const detalhe = [
    `Pontuação: ${i.pontuacao}${i.direcao ? ` (${i.direcao})` : ''}`,
    i.versao ? `versão ${i.versao}` : null,
    br ? `Versão brasileira: ${br.citacao}${br.doi ? ` · DOI ${br.doi}` : ''}` : null,
    i.conferido ? `Texto conferido por ${i.conferido.por}${i.conferido.em ? ` em ${new Date(`${i.conferido.em}T12:00:00`).toLocaleDateString('pt-BR')}` : ''}` : null,
    i.licenca ? `Licença: ${i.licenca}` : null,
  ].filter(Boolean).join(' · ');
  return (
    <li className="flex flex-col gap-1 border-t border-border px-4 py-3" data-contract="fisio-questionarios-item">
      <div className="flex items-start gap-3">
        <div className="flex min-w-0 flex-1 flex-col">
          <span className="font-medium">{titulo}</span>
          <span className="text-xs text-muted-foreground">{[resto.join(' — '), i.regiao].filter(Boolean).join(' · ')}</span>
        </div>
        <SituacaoTexto i={i} />
      </div>
      <span className="text-xs leading-relaxed text-muted-foreground">{detalhe}.</span>
    </li>
  );
}

function Grupo({ titulo, selo, nota, children, contrato }: { titulo: string; selo: ReactNode; nota: string; children: ReactNode; contrato: string }) {
  return (
    <Card data-contract={contrato} className="gap-0 overflow-hidden py-0">
      <div className="flex items-center gap-2 px-4 py-3">
        <h2 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{titulo}</h2>
        <span className="ml-auto">{selo}</span>
      </div>
      <ul className="flex flex-col">{children}</ul>
      <p className="border-t border-border px-4 py-2.5 text-xs text-muted-foreground">{nota}</p>
    </Card>
  );
}

export default function QuestionariosIndex({ instrumentos, bloqueados }: Props) {
  const livres = instrumentos.filter((i) => i.grupo === 'livre');
  const fibro = instrumentos.filter((i) => i.grupo === 'fibromialgia');
  const pelaRede = instrumentos.filter((i) => i.pronto_para_paciente).length;

  return (
    <div data-screen-label="Fisio · Questionários">
      <FisioAreaHeader
        active="pacientes"
        title="Questionários clínicos"
        subtitle="Texto da versão brasileira validada, sem alteração, com a referência na tela. Cada versão fica registrada com a resposta."
      />
      <div className="grid gap-4 p-4 lg:grid-cols-[minmax(0,1fr)_320px]">
        <div className="flex flex-col gap-4">
          <Grupo contrato="fisio-questionarios-livres" titulo="Liberados" selo={<Badge className="bg-success-soft text-success-fg hover:bg-success-soft">uso livre</Badge>} nota="Prontos para usar na ficha do paciente, aba Avaliação. Pelo link, só os de texto conferido.">
            {livres.map((i) => <Linha key={i.codigo} i={i} />)}
          </Grupo>
          {fibro.length > 0 && (
            <Grupo contrato="fisio-questionarios-fibromialgia" titulo="Fibromialgia · pesquisa" selo={<Badge variant="secondary">só em teste</Badge>}
              nota="Ligados em teste e desligados em produção até a licença ser confirmada. Os critérios ACR 2016 só registram as respostas, sem diagnóstico.">
              {fibro.map((i) => <Linha key={i.codigo} i={i} />)}
            </Grupo>
          )}
          <Grupo contrato="fisio-questionarios-bloqueados" titulo="Bloqueados" selo={<Badge variant="destructive">licença paga</Badge>} nota="Exigem licença comercial. Não aparecem na ficha e o sistema recusa resposta.">
            {bloqueados.map((c) => (
              <li key={c} className="border-t border-border px-4 py-2.5 text-sm text-muted-foreground">{NOME_BLOQUEADO[c] ?? c}</li>
            ))}
          </Grupo>
        </div>

        <aside className="flex flex-col gap-4">
          <Card data-contract="fisio-questionarios-como-responde">
            <CardHeader className="pb-2"><CardTitle className="text-base">Como o paciente responde</CardTitle></CardHeader>
            <CardContent className="flex flex-col gap-2 pt-0 text-sm text-muted-foreground">
              <p>Na ficha, aba Avaliação, você registra as respostas do formulário impresso ou pede para o paciente responder pelo link do portal.</p>
              <p>Pelo link, o paciente vê uma frase por vez e não vê a pontuação. O resultado aparece só para você.</p>
              <p>
                Só vai pelo link o questionário com o texto da versão brasileira conferido pela responsável técnica.
                {pelaRede === 0 ? ' Hoje nenhum está conferido.' : ` Hoje: ${pelaRede}.`}
              </p>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4 text-sm text-muted-foreground">
              O sistema soma as respostas como uma calculadora. Não diz se o paciente melhorou nem sugere conduta: a decisão clínica é sua.
            </CardContent>
          </Card>
        </aside>
      </div>
    </div>
  );
}

QuestionariosIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
