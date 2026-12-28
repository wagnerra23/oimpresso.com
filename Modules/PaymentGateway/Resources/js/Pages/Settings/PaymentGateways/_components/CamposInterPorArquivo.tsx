// CamposInterPorArquivo.tsx — dados da conta do Inter por arquivo (CNAB 400, carteira 112).
// Usado no cadastro (SheetNovoGateway) e na edição (DrawerGateway). Contrato: InterCnabDriver::camposObrigatoriosCnab.
import { Field } from './atoms-settings';
import { Input } from '@/Components/ui/input';

interface Props {
  config: Record<string, string>;
  definir: (campo: string, valor: string) => void;
  /** Na edição, campo em branco não muda o que está salvo. */
  atualizar?: boolean;
}

const digitos = (v: string) => v.replace(/\D/g, '');

export default function CamposInterPorArquivo({ config, definir, atualizar = false }: Props) {
  const r = (rotulo: string) => (atualizar ? `${rotulo} (atualizar)` : rotulo);
  const numero = (campo: string, rotulo: string, maximo: number, dica?: string) => (
    <Field label={rotulo}>
      <Input
        value={config[campo] ?? ''}
        onChange={e => definir(campo, digitos(e.target.value).slice(0, maximo))}
        placeholder={dica}
        inputMode="numeric"
        className="h-8 font-mono"
      />
    </Field>
  );
  const texto = (campo: string, rotulo: string, dica?: string) => (
    <Field label={rotulo}>
      <Input value={config[campo] ?? ''} onChange={e => definir(campo, e.target.value)} placeholder={dica} className="h-8" />
    </Field>
  );

  return (
    <>
      <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
        {numero('conta', r('Número da conta'), 9, 'sem o dígito')}
        {numero('conta_dv', r('Dígito da conta'), 1)}
      </div>
      {texto('cedente_nome', r('Nome da empresa'), 'como está na conta do Inter')}
      {numero('cedente_documento', r('CNPJ'), 14, '14 dígitos')}
      {texto('cedente_endereco', r('Endereço da empresa (opcional)'), 'sai no PDF do boleto')}
      <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
        {numero('operacao', r('Número da operação (opcional)'), 7, 'o arquivo de retorno já traz')}
        {numero('proximo_arquivo', r('Próximo arquivo (opcional)'), 7, 'só se já enviou arquivos ao Inter')}
      </div>
      <p className="bg-muted border border-border rounded p-2.5 text-xs text-muted-foreground">
        O sistema gera um arquivo com os boletos do mês e você envia no Internet Banking do Inter. A linha digitável só
        aparece depois que você enviar aqui o arquivo de retorno.
      </p>
    </>
  );
}
