import type { ClienteOpcao } from '../CampoCliente';
import type { VeiculoOpcao } from './tipos';

/**
 * Cliente da OS quando o veículo muda: acompanha o dono do veículo, mas respeita quem foi escolhido à mão.
 * Só vale cliente da lista (ativo): fora dela o campo fica em branco, e a cobrança já usa o dono do veículo.
 */
export function clienteAoTrocar(atual: string, novo: VeiculoOpcao | null | undefined, clientes: ClienteOpcao[], anterior?: VeiculoOpcao): string {
  const eraDoDono = anterior?.contact_id != null && String(anterior.contact_id) === atual;
  if (atual !== '' && !eraDoDono) return atual;
  const dono = novo?.contact_id;
  return dono != null && clientes.some((c) => c.id === dono) ? String(dono) : '';
}
