/**
 * Card NFS-e de Fiscal › Configuração (UC-FCFG-23).
 *
 * A coluna `nfse_provider_configs.serie_default` nasceu com o padrão "RPS". Depois disso o
 * `POST /nfse/configuracao` passou a aceitar só números de até 5 dígitos, e quem tinha a
 * configuração antiga não conseguia salvar nenhum campo do card. A emissão já troca uma
 * série não numérica por "1" (`NfseEmissaoService`), então o formulário abre com "1": a
 * nota não muda.
 */

/** Série da DPS com que o formulário abre: a gravada, se for numérica; senão "1". */
export function serieDpsInicial(serie: string | null | undefined): string {
  const s = (serie ?? '').trim();
  return /^\d{1,5}$/.test(s) ? s : '1';
}

const ROTULOS: Record<string, string> = {
  ambiente: 'Ambiente',
  municipio_codigo_ibge: 'Cidade da empresa',
  servico: 'Serviço que a empresa presta',
  aliquota_iss: 'ISS do serviço',
  prestador_cnpj: 'CNPJ do prestador',
  prestador_im: 'Inscrição municipal',
  serie_default: 'Série da DPS',
  cnae: 'CNAE',
  aliquota_simples_nacional: 'Alíquota efetiva do Simples (%)',
  aliquota_simples_confirmada: 'Confirmação da alíquota do Simples',
  confirmacao: 'Confirmação do ambiente',
  motivo: 'Motivo',
};

/**
 * Aviso do topo do card quando o salvar volta com erro de validação: diz que nada foi
 * salvo e qual campo travou. `null` quando não há erro.
 */
export function avisoErroNfse(errors: Record<string, string | undefined>): string | null {
  const campos = Object.keys(errors)
    .filter((k) => errors[k])
    .map((k) => ROTULOS[k] ?? (k.startsWith('iss_por_servico') ? 'ISS dos outros serviços' : k))
    .filter((r, i, todos) => todos.indexOf(r) === i);
  if (campos.length === 0) return null;
  return `Nada foi salvo. Corrija ${campos.length === 1 ? 'o campo' : 'os campos'}: ${campos.join(', ')}.`;
}
