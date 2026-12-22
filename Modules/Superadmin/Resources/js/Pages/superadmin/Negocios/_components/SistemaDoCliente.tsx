// Office ou online: as peças que dizem de qual sistema é o cliente, se ele usa e o que tem contratado.
// Desenho aprovado por [W] em 2026-12-22: prototipo-ui/cowork/Wagner/clientes-plataforma.html.
// Lista e ficha usam as MESMAS peças, para a linha e o drawer nunca discordarem.

import { Badge } from '@/Components/ui/badge';
import { cn } from '@/Lib/utils';
import { plural } from '../../_components/assinatura';
import { Linha, Secao } from './SecoesDoDetalhe';

export type Sistema = 'office' | 'online';

/** Dias desde o último sinal; `null` = nunca. */
export interface Sinal {
  em_uso: boolean;
  conferir: boolean;
  programa: number | null;
  venda: number | null;
}

export interface Maquinas {
  total: number;
  versao: string | null;
}

export interface Pessoas {
  tipo: 'associacao' | 'clinica';
  total: number;
}

export function ha(dias: number): string {
  if (dias === 0) return 'hoje';
  if (dias === 1) return 'ontem';
  return dias < 60 ? `há ${dias} dias` : `há ${Math.round(dias / 30)} meses`;
}

/** O que aparece embaixo da situação de uso. Sinal do outro sistema só entra quando existe. */
export function linhasDeUso(sistema: Sistema, s: Sinal): string[] {
  const linhas: string[] = [];
  if (sistema === 'office' || s.programa !== null) linhas.push(`Programa: ${s.programa === null ? 'nunca abriu' : ha(s.programa)}`);
  if (sistema === 'online' || s.venda !== null) linhas.push(`Venda online: ${s.venda === null ? 'nenhuma' : ha(s.venda)}`);
  return linhas;
}

type Tom = 'ok' | 'aviso' | 'erro' | 'neutro';
const COR: Record<Tom, string> = {
  ok: 'text-success-fg',
  aviso: 'text-warning-fg',
  erro: 'text-destructive-fg',
  neutro: 'text-muted-foreground',
};

/** Situação sem fundo (PT-01): ponto + texto colorido. */
export function Situacao({ tom, children }: { tom: Tom; children: string }) {
  return (
    <span className={cn('inline-flex items-center gap-2', COR[tom])}>
      <span aria-hidden="true" className="size-2 shrink-0 rounded-full bg-current" />
      {children}
    </span>
  );
}

export const SituacaoDeUso = ({ sinal }: { sinal: Sinal }) => (
  <Situacao tom={sinal.em_uso ? 'ok' : 'neutro'}>{sinal.em_uso ? 'Em uso' : 'Sem uso recente'}</Situacao>
);

export const SituacaoDaLicenca = ({ bloqueado }: { bloqueado: boolean }) => (
  <Situacao tom={bloqueado ? 'erro' : 'ok'}>{bloqueado ? 'Licença bloqueada' : 'Licença liberada'}</Situacao>
);

/** Recebe o rótulo do `RotuloAssinatura` (back), nunca o enum. */
export function SituacaoDaAssinatura({ rotulo }: { rotulo: string }) {
  if (rotulo === 'Ativa') return <Situacao tom="ok">Assinatura vigente</Situacao>;
  if (rotulo === 'Sem assinatura') return <Situacao tom="neutro">Sem assinatura</Situacao>;
  return <Situacao tom={rotulo === 'Bloqueada' ? 'erro' : 'aviso'}>{`Assinatura ${rotulo.toLowerCase()}`}</Situacao>;
}

export const SeloDoSistema = ({ sistema }: { sistema: Sistema }) => (
  <Badge variant="outline" className={cn('text-sm font-normal', sistema === 'online' && 'border-primary text-primary')}>
    {sistema === 'office' ? 'Office' : 'Online'}
  </Badge>
);

export const maquinasEVersao = (m: Maquinas) =>
  m.total === 0 ? 'Nenhuma máquina' : plural(m.total, 'máquina', 'máquinas') + (m.versao ? `, versão ${m.versao}` : '');

export function AvisoConferir() {
  return (
    <p role="note" className="border-b bg-warning-soft px-5 py-3 text-sm text-foreground">
      Está marcada como online, mas abriu o programa do Office. Confira se a marcação está certa.
    </p>
  );
}

/** Seção Office da ficha: só para quem é do Office ou abriu o programa. */
export function SecaoOffice({ id, sistema, bloqueado, sinal, maquinas }: { id: number; sistema: Sistema; bloqueado: boolean; sinal: Sinal; maquinas: Maquinas }) {
  if (sistema !== 'office' && maquinas.total === 0) return null;
  return (
    <Secao titulo="Office">
      <div className="flex flex-col gap-2" data-contract="superadmin.negocios.drawer-office">
        <Linha rotulo="Licença" valor={<SituacaoDaLicenca bloqueado={bloqueado} />} />
        <Linha rotulo="Último uso do programa" valor={sinal.programa === null ? 'nunca abriu' : ha(sinal.programa)} />
        <Linha rotulo="Máquinas" valor={maquinas.total} />
        <Linha rotulo="Versão" valor={maquinas.versao} />
        {/* Link comum: a tela é do módulo Office Impresso. */}
        <a href={`/officeimpresso/licenca_computado/licencas/${id}`} className="mt-1 inline-flex min-h-11 items-center text-sm font-medium text-primary hover:underline">
          Abrir licenças e máquinas
        </a>
      </div>
    </Secao>
  );
}

export function textoDePessoas(p: Pessoas): string {
  return p.tipo === 'clinica' ? plural(p.total, 'paciente', 'pacientes') : plural(p.total, 'associado ativo', 'associados ativos');
}
