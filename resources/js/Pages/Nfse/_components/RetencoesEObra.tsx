// INSS, imposto de renda, material e obra na NFS-e (UC-NFSEM-12 e 13). Só aparece com a função da empresa ligada.
import { Grid, Stack } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import type { Campos, Obra } from './retencoesDeclaradas';

const SEM = 'nao';

export default function RetencoesEObra({ funcoes, data, setData, errors }: {
  funcoes: string[];
  data: Campos;
  setData: {
    (campo: 'inss' | 'irrf' | 'material_inss' | 'material_iss', valor: string): void;
    (campo: 'obra', valor: Obra): void;
  };
  errors: Record<string, string | undefined>;
}) {
  const erro = (campo: string) => errors[campo] && <p role="alert" className="text-xs text-destructive">{errors[campo]}</p>;
  const texto = (id: keyof Obra, rotulo: string, dica?: string) => (
    <Stack gap={1}>
      <Label htmlFor={`obra_${id}`} className="text-xs">{rotulo}</Label>
      <Input id={`obra_${id}`} value={data.obra[id]} placeholder={dica} onChange={(e) => setData('obra', { ...data.obra, [id]: e.target.value })} />
      {erro(`obra.${id}`)}
    </Stack>
  );
  const valor = (id: 'material_inss' | 'material_iss', rotulo: string) => (
    <Stack gap={1}>
      <Label htmlFor={id} className="text-xs">{rotulo}</Label>
      <Input id={id} type="number" step="0.01" min="0" value={data[id]} onChange={(e) => setData(id, e.target.value)} />
      {erro(id)}
    </Stack>
  );
  const taxa = (id: 'inss' | 'irrf', rotulo: string, opcoes: Array<[string, string]>) => (
    <Stack gap={1}>
      <Label htmlFor={id} className="text-xs">{rotulo}</Label>
      <Select value={data[id] || SEM} onValueChange={(v) => setData(id, v === SEM ? '' : v)}>
        <SelectTrigger id={id}><SelectValue /></SelectTrigger>
        <SelectContent>
          <SafeSelectItem value={SEM}>Não retém</SafeSelectItem>
          {opcoes.map(([v, t]) => <SafeSelectItem key={v} value={v}>{t}</SafeSelectItem>)}
        </SelectContent>
      </Select>
      {erro(id)}
    </Stack>
  );

  return (
    <Stack gap={4} data-contract="nfse-retencoes-obra">
      {funcoes.includes('nfse_inss_irrf') && (
        <Stack gap={2}>
          <Grid min="sm" gap={3}>
            {taxa('inss', 'INSS retido pelo cliente', [['11', '11%, mão de obra ou empreitada'], ['3.5', '3,5%, contribuição sobre a receita']])}
            {valor('material_inss', 'Material fora da base do INSS')}
            {taxa('irrf', 'Imposto de renda retido', [['1.5', '1,5%, serviço profissional'], ['1', '1%, limpeza, segurança ou mão de obra']])}
          </Grid>
          <p className="text-xs text-muted-foreground">
            Só para cliente com CNPJ. No Simples, o INSS é retido apenas no Anexo IV e o imposto de renda não é retido.
          </p>
        </Stack>
      )}
      {funcoes.includes('nfse_obra') && (
        <Stack gap={2}>
          <Grid cols={2} gap={3}>
            {texto('cno', 'Número da obra no CNO')}
            {valor('material_iss', 'Material que você forneceu, fora da base do ISS')}
          </Grid>
          <p className="text-xs text-muted-foreground">Sem o número, preencha o endereço da obra.</p>
          <Grid cols={2} gap={3}>
            {texto('cep', 'CEP da obra', '00000-000')}
            {texto('endereco', 'Rua da obra')}
            {texto('numero', 'Número')}
            {texto('bairro', 'Bairro')}
          </Grid>
        </Stack>
      )}
    </Stack>
  );
}
