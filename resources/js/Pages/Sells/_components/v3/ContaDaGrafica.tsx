// Acabamentos e conta da linha no lançamento da Venda V3 (US-SELL-087 · UC-V443).
// A conta é do servidor (useContaDaLinha); aqui ela aparece parcela a parcela.

import { Inline, Stack } from '@/Components/layout';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Aviso, Lbl, Res } from './primitivos';
import { medidaCurta } from './calculo-item';
import { brl } from './numeros';
import {
  explicacaoDaArea,
  pedeNumero,
  textoDoAcabamento,
  type AcabamentoDoCatalogo,
  type AcabamentosMarcados,
  type ContaDaLinha,
} from './grafica-dominio';

const COBRANCA: Record<string, string> = { unitario: 'por unidade', m_linear: 'por metro', m2: 'por m²', fixo: 'valor fixo' };

export function AcabamentosDoItem({
  catalogo,
  marcados,
  onChange,
}: {
  catalogo: AcabamentoDoCatalogo[];
  marcados: AcabamentosMarcados;
  onChange: (m: AcabamentosMarcados) => void;
}) {
  if (catalogo.length === 0) return null;
  const alternar = (id: number, ligado: boolean) => {
    const { [id]: _fora, ...resto } = marcados;
    onChange(ligado ? { ...resto, [id]: '' } : resto);
  };
  return (
    <div>
      <Lbl>Acabamentos</Lbl>
      <Stack gap={2}>
        {catalogo.map((a) => {
          const campo = pedeNumero(a.tipo);
          const ligado = marcados[a.id] !== undefined;
          return (
            <Inline key={a.id} gap={2} align="center" wrap>
              <Checkbox id={`v3-acab-${a.id}`} checked={ligado} onCheckedChange={(v) => alternar(a.id, v === true)} />
              <Label htmlFor={`v3-acab-${a.id}`} className="text-[13px] font-normal leading-[1.4]">
                {a.nome}
              </Label>
              <span className="text-[11.5px] leading-[1.4] text-muted-foreground">
                {brl(a.preco)} {COBRANCA[a.tipo] ?? ''}
              </span>
              {ligado && campo && (
                <Input
                  aria-label={campo === 'quantidade' ? `Quantidade de ${a.nome}` : `Metros de ${a.nome}`}
                  inputMode="decimal"
                  value={marcados[a.id]}
                  onChange={(e) => onChange({ ...marcados, [a.id]: e.target.value })}
                  placeholder={campo === 'quantidade' ? 'Total de unidades' : 'Metros (vazio = perímetro)'}
                  className="ml-auto w-[210px]"
                />
              )}
            </Inline>
          );
        })}
      </Stack>
    </div>
  );
}

/** A conta parcela a parcela; também é o que o detalhe do item mostra na linha já lançada. */
export function ResumoDaConta({ conta }: { conta: ContaDaLinha }) {
  const motivo = explicacaoDaArea(conta);
  return (
    <div data-testid="v3-conta-da-grafica">
      {/* Sem perda, mínimo ou emenda a área cobrada é a das peças: dizer a mesma conta duas vezes não ajuda. */}
      {(motivo || conta.quantidade !== conta.area_m2) && <Res l="Área das peças" v={`${medidaCurta(conta.area_m2)} m²`} />}
      <Res l={motivo ? `Área cobrada (${motivo})` : 'Área cobrada'} v={`${medidaCurta(conta.quantidade)} m²`} />
      <Res l={`${conta.material} a ${brl(conta.preco_m2)} o m²`} v={brl(conta.subtotal)} />
      {conta.acabamentos.map((a) => (
        <Res key={`${a.acabamento_id ?? 'emenda'}`} l={textoDoAcabamento(a)} v={brl(a.valor)} />
      ))}
    </div>
  );
}

export function SituacaoDaConta({ falta, erro, calculando }: { falta: string | null; erro: string | null; calculando: boolean }) {
  if (erro) return <Aviso tom="destructive" titulo="Não deu para calcular">{erro}</Aviso>;
  const texto = falta ?? (calculando ? 'Calculando o preço…' : null);
  return texto ? (
    <span role="status" className="text-[11.5px] leading-[1.4] text-muted-foreground">
      {texto}
    </span>
  ) : null;
}
