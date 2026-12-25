// Rótulo de cada campo do cadastro de veículo, na ordem do formulário (Create e Edit têm os
// mesmos campos — paridade do charter). Alimenta o resumo de erros do topo.
export const ROTULOS_VEICULO: Record<string, string> = {
  plate: 'Placa principal',
  secondary_plate: 'Placa secundária',
  contact_id: 'Cliente',
  brand: 'Marca',
  model: 'Modelo',
  chassis: 'Chassi',
  secondary_chassis: 'Chassi secundário',
  vehicle_type: 'Tipo',
  manufacture_year: 'Ano fabricação',
  model_year: 'Ano modelo',
  renavam: 'Renavam',
  engine: 'Motor',
  fuel_type: 'Combustível',
  color: 'Cor',
  mileage_at_entry: 'KM entrada',
  next_service_km: 'Próxima revisão (km)',
  next_service_date: 'Próxima revisão (data)',
  notes: 'Observações',
};
