// FisioPacienteHeader — header da ficha do paciente, com as 5 abas do protótipo.
//
// Âncora: `prototipo-ui/cowork/Wagner/prototipos/fisio/Evolucao.dc.html` (e Prescricao,
// Avaliacao, Financeiro, Laudo): contexto "Fisio · Pacientes · Nome", o nome como título e a
// barra "Evolução · Programa · Avaliação · Pacote e cobrança · Documentos".
//
// Cada aba é uma URL própria — `/fisio/pacientes/{id}`, `/programa`, `/avaliacao`, `/pacote`,
// `/documentos` — para o voltar do navegador funcionar, a Agenda e o Painel poderem abrir
// direto na aba certa e o link poder ser mandado a um colega. Antes a ficha era um scroll
// único de 8 cartões e "Pacote e cobrança" não tinha nenhum link que levasse até ela.

import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { PageHeader } from '@/Components/PageHeader';
import PageHeaderTabs, { type PageHeaderGhost } from '@/Components/shared/PageHeaderTabs';

export type AbaPaciente = 'evolucao' | 'programa' | 'avaliacao' | 'pacote' | 'documentos';

const ABAS: Array<[AbaPaciente, string, string, string]> = [
  ['evolucao', 'Evolução', '', 'activity'],
  ['programa', 'Programa', '/programa', 'dumbbell'],
  ['avaliacao', 'Avaliação', '/avaliacao', 'clipboard-list'],
  ['pacote', 'Pacote e cobrança', '/pacote', 'receipt'],
  ['documentos', 'Documentos', '/documentos', 'file-text'],
];

/** URL de uma aba da ficha. */
function urlDaFicha(pacienteId: number, aba: AbaPaciente = 'evolucao'): string {
  const sufixo = ABAS.find(([k]) => k === aba)?.[2] ?? '';
  return `/fisio/pacientes/${pacienteId}${sufixo}`;
}

export interface FisioPacienteHeaderProps {
  paciente: { id: number; nome: string | null };
  ativa: AbaPaciente;
  subtitle?: ReactNode;
  actions?: ReactNode;
}

export default function FisioPacienteHeader({ paciente, ativa, subtitle, actions }: FisioPacienteHeaderProps) {
  const nome = paciente.nome ?? 'Paciente';
  const ghosts: PageHeaderGhost[] = ABAS.map(([key, label, , icon]) => ({
    key,
    label,
    href: urlDaFicha(paciente.id, key),
    icon,
  }));

  return (
    <div data-contract="fisio-paciente-header">
      {/* Contexto do protótipo (`.ph-ctx`): de onde se veio, clicável. */}
      <nav aria-label="Caminho" className="-mb-5 px-6 pt-4 text-xs text-muted-foreground">
        <Link href="/fisio" className="hover:text-foreground hover:underline">Fisioterapia</Link>
        <span aria-hidden> · </span>
        <Link href="/fisio/pacientes" className="hover:text-foreground hover:underline">Pacientes</Link>
        <span aria-hidden> · </span>
        <span aria-current="page">{nome}</span>
      </nav>
      <PageHeader
        title={nome}
        subtitle={subtitle}
        actions={actions}
        below={
          <div className="px-6 pt-[15px]">
            <PageHeaderTabs
              ghosts={ghosts}
              activeGhostKey={ativa}
              group="saude"
              maxVisible={ghosts.length}
              scrollable
              density="compact"
            />
          </div>
        }
      />
    </div>
  );
}
