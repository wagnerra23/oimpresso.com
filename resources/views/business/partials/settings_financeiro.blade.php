{{-- Aba "Financeiro": régua de cobrança (US-FIN-071). Mora em common_settings[financeiro_regua_cobranca];
     quem lê é Modules\Financeiro\Services\ReguaCobrancaConfig::de(), que aceita os dias como texto "1, 5, 15". --}}
@php($regua = (array) ($common_settings['financeiro_regua_cobranca'] ?? []))
@php($reguaDias = is_array($regua['dias'] ?? null) ? implode(', ', $regua['dias']) : ($regua['dias'] ?? '1, 5, 15'))
@php($reguaDiasAntes = is_array($regua['dias_antes'] ?? null) ? implode(', ', $regua['dias_antes']) : ($regua['dias_antes'] ?? ''))
<div class="pos-tab-content">
    <div class="row">
        <div class="col-sm-12">
            <div class="form-group">
                <div class="checkbox">
                    <label>
                        {{-- Desmarcado manda 0: sem o hidden, desligar não chegaria ao salvar. --}}
                        <input type="hidden" name="common_settings[financeiro_regua_cobranca][ativo]" value="0">
                        {!! Form::checkbox('common_settings[financeiro_regua_cobranca][ativo]', 1, ! empty($regua['ativo']), ['class' => 'input-icheck', 'id' => 'financeiro_regua_ativo']) !!}
                        Enviar lembrete de cobrança
                    </label>
                    <p class="help-block">E-mail ao cliente quando o título a receber vence e não é pago. Cliente que recusou e-mail não recebe.</p>
                </div>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('financeiro_regua_dias', 'Dias após o vencimento:') !!}
                {!! Form::text('common_settings[financeiro_regua_cobranca][dias]', $reguaDias, ['class' => 'form-control', 'id' => 'financeiro_regua_dias']) !!}
                <p class="help-block">Separados por vírgula. Na última etapa o vendedor recebe uma tarefa para cobrar.</p>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                {{-- US-FIN-033: vazio = não avisa antes. O objeto inteiro vai no POST, então o campo precisa estar aqui. --}}
                {!! Form::label('financeiro_regua_dias_antes', 'Dias antes do vencimento:') !!}
                {!! Form::text('common_settings[financeiro_regua_cobranca][dias_antes]', $reguaDiasAntes, ['class' => 'form-control', 'id' => 'financeiro_regua_dias_antes', 'placeholder' => 'ex.: 3']) !!}
                <p class="help-block">Vazio = não avisa antes. Ex.: 3 avisa três dias antes de vencer.</p>
            </div>
        </div>
        <div class="col-sm-12">
            <div class="form-group">
                <div class="checkbox">
                    <label>
                        {{-- US-FIN-033 · US-RB-059: o objeto inteiro vai no POST; sem o campo aqui, salvar pela Blade apagaria a opção. --}}
                        <input type="hidden" name="common_settings[financeiro_regua_cobranca][whatsapp]" value="0">
                        {!! Form::checkbox('common_settings[financeiro_regua_cobranca][whatsapp]', 1, ! empty($regua['whatsapp']), ['class' => 'input-icheck', 'id' => 'financeiro_regua_whatsapp']) !!}
                        Também por WhatsApp
                    </label>
                    <p class="help-block">Sai pelo WhatsApp marcado "atende cobrança" em Atendimento › Canais; sem marca, pelo de saída padrão.</p>
                </div>
            </div>
        </div>
        <div class="col-sm-12">
            <div class="form-group">
                <div class="checkbox">
                    <label>
                        {{-- US-RB-060: mesmo motivo do whatsapp — o objeto inteiro vai no POST. --}}
                        <input type="hidden" name="common_settings[financeiro_regua_cobranca][ao_emitir]" value="0">
                        {!! Form::checkbox('common_settings[financeiro_regua_cobranca][ao_emitir]', 1, ! empty($regua['ao_emitir']), ['class' => 'input-icheck', 'id' => 'financeiro_regua_ao_emitir']) !!}
                        Enviar a cobrança ao emitir
                    </label>
                    <p class="help-block">Quando um boleto ou Pix é emitido, o cliente recebe valor, vencimento e como pagar. Pix Automático e cartão não, porque o débito é automático.</p>
                </div>
            </div>
        </div>
    </div>
</div>
