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
  if (i.pronto_para_paciente) return <Badge className="bg-success-soft text-success-fg hover:bg-success-soft">Texto conferido · vai pelo link</Badge>;
  if (!i.texto_pendente) return <Badge variant="secondary">Texto conferido</Badge>;
  return <Badge variant="outline">Texto da versão BR a conferir</Badge>;
}

function Linha({ i }: { i: InstrumentoCatalogo }) {
  const br = i.referencias.find((r) => r.tipo === 'brasileira');
  return (
    <li className="flex flex-col gap-1.5 border-b border-border py-3 last:border-b-0" data-contract="fisio-questionarios-item">
      <div className="flex flex-wrap items-center gap-2">
        <span className="font-medium">{i.nome}</span>
        <span className="text-sm text-muted-foreground">· {i.regiao}</span>
        <span className="ml-auto flex flex-wrap gap-1.5"><SituacaoTexto i={i} /></span>
      </div>
      <span className="text-xs text-muted-foreground">
        Pontuação: {i.pontuacao}{i.faixa_escore ? ` · de ${i.faixa_escore[0]} a ${i.faixa_escore[1]}` : ''}{i.direcao ? ` · ${i.direcao}` : ''}
        {i.versao ? ` · versão ${i.versao}` : ''}
      </span>
      {br && <span className="text-xs text-muted-foreground">Versão brasileira: {br.citacao}{br.doi ? ` · DOI ${br.doi}` : ''}</span>}
      {i.conferido && <span className="text-xs text-muted-foreground">Texto conferido por {i.conferido.por}{i.conferido.em ? ` em ${new Date(`${i.conferido.em}T12:00:00`).toLocaleDateString('pt-BR')}` : ''}.</span>}
      {i.licenca && <span className="text-xs text-muted-foreground">Licença: {i.licenca}.</span>}
    </li>
  );
}

function Grupo({ titulo, selo, nota, children, contrato }: { titulo: string; selo: ReactNode; nota: string; children: ReactNode; contrato: string }) {
  return (
    <Card data-contract={contrato}>
      <CardHeader className="flex flex-row flex-wrap items-center gap-2 space-y-0 pb-2">
        <CardTitle className="text-base">{titulo}</CardTitle>
        {selo}
        <span className="w-full text-sm text-muted-foreground">{nota}</span>
      </CardHeader>
      <CardContent className="pt-0">
        <ul className="flex flex-col">{children}</ul>
      </CardContent>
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
          <Grupo contrato="fisio-questionarios-livres" titulo="Liberados" selo={<Badge className="bg-success-soft text-success-fg hover:bg-success-soft">uso livre</Badge>} nota="Prontos para usar na ficha do paciente, aba Avaliação.">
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
              <li key={c} className="border-b border-border py-3 text-sm text-muted-foreground last:border-b-0">{NOME_BLOQUEADO[c] ?? c}</li>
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
