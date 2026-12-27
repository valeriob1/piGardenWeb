@extends(backpack_view('blank'))

@section('body_class', 'zone-edit')

@section('header')
    <section class="container-fluid d-flex flex-wrap align-items-baseline justify-content-between mb-2 d-print-none">
      <h1 class="mb-0 mr-3">
        {{ trans('pigarden.zone') . ' ' . (is_null($zone) ? '' : $zone->name_stripped) }}
      </h1>
      <ol class="breadcrumb bg-transparent p-0 mb-0 d-none d-lg-flex">
        <li class="breadcrumb-item"><a href="{{ url('admin') }}">{{ config('backpack.base.project_name') }}</a></li>
        <li class="breadcrumb-item active" aria-current="page">{{ trans('pigarden.zone')  . ' ' . (is_null($zone) ? '' : $zone->name_stripped)}}</li>
      </ol>
    </section>
@endsection

@section('before_styles')
    <link href="{{ asset("vendor/adminlte/bower_components/select2/dist/css/select2.min.css") }}" rel="stylesheet">
@endsection

@section('after_styles')
    <link href="{{ asset("css/pigarden.css") }}" rel="stylesheet">
    <link href="{{ asset('css/icheck/line/blue.css') }}" rel="stylesheet">
    <link href="{{ asset("css/bootstrap-switch.min.css") }}" rel="stylesheet">
@endsection

@section('content')

    @include('_partials.pigarden_error')

    @include('_partials.errors')

    @if(!empty($zone))
    <div class="row">
        <div class="col-12">
            @include('_partials.zone', ['zone' => $zone, 'force' => true])
        </div>
    </div>

    <form action="{{route('cron.put', [$zone->name])}}" method="post">
        {{ csrf_field() }}
        {{-- Openings and closings are saved together --}}
        <input type="hidden" name="type" value="all">
        <div class="row">
            @foreach(['open', 'close'] as $type)
            <div class="col-12 col-md-6">
                <div class="card box-cron mb-3">
                    <div class="card-header py-2 text-center">
                        <div class="card-title mb-0 font-weight-bold">{{ trans('pigarden.cron.'.$type.'_title') }}</div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table id="table-{{$type}}-cron" class="table table-cron table-striped table-hover table-borderless no-margin with-tools">
                                <tbody>
                                    @if( !is_null(old($type)) && false )
                                        <div><pre><?php print_r(old($type))?></pre></div>
                                    @else
                                    @foreach( (!is_null(old($type)) ? old($type) : ( !is_null(old('type')) ? array() : $cron[$type]) ) as $k => $item)
                                    <tr id="{{$type}}-row-{{$k}}" class="{{$type}}-row" data-cronrow="{{$k}}">
                                        <td class="tools">
                                            @if(backpack_user()->hasPermissionTo('manage cron zones', backpack_guard_name()))
                                            <div class="wrp-switch-cron-item">
                                                {{-- !! Form::checkbox("{$type}[$k][enable]", '1', (empty($item['enable']) ? false : true), ['class' => 'switch-cron-item', 'id' => "$type-enable-".$k, 'data-crontype' => "$type", 'data-cronrow' => "$k"] ) !! --}}
                                                <input
                                                    type="checkbox"
                                                    name="{{"{$type}[$k][enable]"}}"
                                                    value="1"
                                                    {{ (empty($item['enable']) ? '' : 'checked') }}
                                                    class="switch-cron-item"
                                                    id="{{"$type-enable-".$k}}"
                                                    data-crontype="{{$type}}"
                                                    data-cronrow="{{$k}}"
                                                />
                                            </div>
                                            @endif
                                            <div class="overlay-disabled-cron"></div>
                                            <ul class="cron-item-text"></ul>
                                            {{-- $item['string']  --}}
                                            {{-- !! Form::hidden("{$type}[$k][min]", (is_array($item['min']) ? implode(',',$item['min']) : $item['min']), ['id'=>"$type-min-".$k]) !! --}}
                                            {{-- !! Form::hidden("{$type}[$k][hour]", (is_array($item['hour']) ? implode(',',$item['hour']) : $item['hour']), ['id'=>"$type-hour-".$k]) !! --}}
                                            {{-- !! Form::hidden("{$type}[$k][dom]", (is_array($item['dom']) ? implode(',',$item['dom']) : $item['dom']), ['id'=>"$type-dom-".$k]) !! --}}
                                            {{-- !! Form::hidden("{$type}[$k][month]", (is_array($item['month']) ? implode(',',$item['month']) : $item['month']), ['id'=>"$type-month-".$k]) !! --}}
                                            {{-- !! Form::hidden("{$type}[$k][dow]", (is_array($item['dow']) ? implode(',',$item['dow']) : $item['dow']), ['id'=>"$type-dow-".$k]) !! --}}

                                            <input type="hidden" name="{{ "{$type}[$k][min]" }}" value="{{ (is_array($item['min']) ? implode(',',$item['min']) : $item['min']) }}" id="{{"$type-min-".$k}}" />
                                            <input type="hidden" name="{{ "{$type}[$k][hour]" }}" value="{{ (is_array($item['hour']) ? implode(',',$item['hour']) : $item['hour']) }}" id="{{"$type-hour-".$k}}" />
                                            <input type="hidden" name="{{ "{$type}[$k][dom]" }}" value="{{ (is_array($item['dom']) ? implode(',',$item['dom']) : $item['dom']) }}" id="{{"$type-dom-".$k}}" />
                                            <input type="hidden" name="{{ "{$type}[$k][month]" }}" value="{{ (is_array($item['month']) ? implode(',',$item['month']) : $item['month']) }}" id="{{"$type-month-".$k}}" />
                                            <input type="hidden" name="{{ "{$type}[$k][dow]" }}" value="{{ (is_array($item['dow']) ? implode(',',$item['dow']) : $item['dow']) }}" id="{{"$type-dow-".$k}}" />

                                            <div class="tools-wrp">
                                                @if(backpack_user()->hasPermissionTo('manage cron zones', backpack_guard_name()))
                                                <a href="#" class="{{$type}}-cron-modify" id="{{$type}}-cron-modify-{{$k}}" data-toggle="modal" data-target="#cronModal" data-crontype="{{$type}}" data-cronrow="{{$k}}">
                                                    <i class="fa fa-pencil" aria-hidden="true"></i>
                                                </a>
                                                <a href="#" class="{{$type}}-cron-delete" id="{{$type}}-cron-delete-{{$k}}">
                                                    <i class="fa fa-trash" aria-hidden="true"></i>
                                                </a>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                    @endforeach
                                    @endif
                                </tbody>
                                <tfoot>
                                    <tr><td><i>{{trans('cron.no_scheduling')}}</i></td></tr>
                                </tfoot>
                            </table>
                        </div>
                        <div class="card-footer clearfix" style="display: block;">
                            @if(backpack_user()->hasPermissionTo('manage cron zones', backpack_guard_name()))
                            <a hred="#" class="btn btn-secondary float-right" data-toggle="modal" data-target="#cronModal" data-crontype="{{$type}}" data-cronrow=""><i class="fa fa-plus"></i> {{trans('cron.add')}}</a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
            @endforeach
        </div>
        @if(backpack_user()->hasPermissionTo('manage cron zones', backpack_guard_name()))
        <div class="text-center mb-3">
            <button type="submit" class="btn btn-primary" id="cron-save"><i class="fa fa-save"></i> {{trans('cron.save')}}</button>
        </div>
        @endif
    </form>

    @if(false && $manageSchedule)
    <div class="row">
        <div class="col-12 col-md-6">
            <div class="card box-cron mb-3">
                <div class="card-header py-2 text-center">
                    <div class="card-title mb-0 font-weight-bold">{{ trans('pigarden.schedule.irrigation_title') }}</div>
                </div>
                <div class="card-body">
                    @if(!empty($scheduleZone['after']))
                        <p class="text-center font-italic">{{ trans('pigarden.schedule.in_sequence_msg') }}</p>
                        <p class="text-center font-italic"><a href="{{route('zone.edit', ['zone' => App\ScheduleHelper::aliasIsInSequence($zone->name, $sequenceSchedule)])}}">{{ trans('pigarden.schedule.manage_the_sequence') }}</a></p>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6">
            <div class="card box-cron mb-3">
                <div class="card-header py-2 text-center">
                    <div class="card-title mb-0 font-weight-bold">{{ trans('pigarden.schedule.sequence_title') }}</div>
                </div>
                <div class="card-body">
                    @forelse($sequenceZone as $seq)
                        <p>
                            <span>{{$seq['alias']}}}</span>
                            <input name="duration[{{$seq['alias']}}]" value="{{$seq['duration']}}" />
                        </p>
                    @empty
                        <p class="text-center font-italic">Nessuna sequenza definita</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{--
        <pre>
            {{ print_r($sequenceSchedule) }}


            {{ print_r($schedule) }}

        </pre>
    --}}
    @endif









    <!-- Modal -->
    <div class="modal fade" id="cronModal" tabindex="-1" role="dialog" aria-labelledby="cronModalLabel">
      <div class="modal-dialog" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="cronModalLabel">Cron schedule</h4>
          </div>
          <div class="modal-body">
            <div class="form-group">
                {{--
                {{ Form::label('cron-min', trans('cron.min.title')) }}
                <div>{{ Form::select('cron-min', \App\CronHelper::getMinSelectItemArray('min-*'), null, ['multiple' => 'multiple', 'class' => 'form-control', 'style' => 'width:100%;']) }}</div>
                --}}
                <label for="cron-min">{{trans('cron.min.title')}}</label>
                <div>
                    <select name="cron-min" id="cron-min" multiple="multiple" class="form-control" style="width:100%;">
                        @foreach(\App\CronHelper::getMinSelectItemArray('min-*') as $v => $t)
                        <option value="{{$v}}">{{$t}}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="form-group">
                {{--
                {{ Form::label('cron-hour', trans('cron.hour.title')) }}
                <div>{{ Form::select('cron-hour', \App\CronHelper::getHourSelectItemArray(), null, ['multiple' => 'multiple', 'class' => 'form-control', 'style' => 'width:100%;']) }}</div>
                --}}
                <label for="cron-hour">{{trans('cron.hour.title')}}</label>
                <select name="cron-hour" id="cron-hour" multiple="multiple" class="form-control" style="width:100%;">
                    @foreach(\App\CronHelper::getHourSelectItemArray() as $v => $t)
                        <option value="{{$v}}">{{$t}}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                {{--
                {{ Form::label('cron-dom', trans('cron.dom.title')) }}
                <div>{{ Form::select('cron-dom', \App\CronHelper::getDomSelectItemArray(), null, ['multiple' => 'multiple', 'class' => 'form-control', 'style' => 'width:100%;']) }}</div>
                --}}
                <label for="cron-dom">{{trans('cron.dom.title')}}</label>
                <select name="cron-dom" id="cron-dom" multiple="multiple" class="form-control" style="width:100%;">
                    @foreach(\App\CronHelper::getDomSelectItemArray() as $v => $t)
                        <option value="{{$v}}">{{$t}}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                {{--
                {{ Form::label('cron-month', trans('cron.month.title')) }}
                <div>{{ Form::select('cron-month', \App\CronHelper::getMonthSelectItemArray(), null, ['multiple' => 'multiple', 'class' => 'form-control', 'style' => 'width:100%;']) }}</div>
                --}}
                <label for="cron-month">{{trans('cron.month.title')}}</label>
                <select name="cron-month" id="cron-month" multiple="multiple" class="form-control" style="width:100%;">
                    @foreach(\App\CronHelper::getMonthSelectItemArray() as $v => $t)
                        <option value="{{$v}}">{{$t}}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                {{--
                {{ Form::label('cron-dow', trans('cron.dow.title')) }}
                <div>{{ Form::select('cron-dow', \App\CronHelper::getDowSelectItemArray(), null, ['multiple' => 'multiple', 'class' => 'form-control', 'style' => 'width:100%;']) }}</div>
                --}}
                <label for="cron-dow">{{trans('cron.dow.title')}}</label>
                <select name="cron-dow" id="cron-dow" multiple="multiple" class="form-control" style="width:100%;">
                    @foreach(\App\CronHelper::getDowSelectItemArray() as $v => $t)
                        <option value="{{$v}}">{{$t}}</option>
                    @endforeach
                </select>
            </div>

            <input name="cron-type" type='hidden' value="" />
            <input name="cron-row" type='hidden' value="" />

          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-default" data-dismiss="modal">{{trans('pigarden.cancel')}}</button>
            <button type="button" class="btn btn-primary" id="cron-modal-confirm">{{trans('pigarden.confirm')}}</button>
          </div>
        </div>
      </div>
    </div>

    @endif

@endsection

@section('after_scripts')
    <script src="{{ asset('js/icheck.min.js') }}"></script>
    <script src="{{ asset('js/bootstrap-switch.js') }}"></script>
    <script src="{{ asset('vendor/adminlte/bower_components/select2/dist/js/select2.min.js') }}"></script>
    <script src="{{ asset('js/base.js') }}?v={{ @filemtime(public_path('js/base.js')) }}"></script>
    <script>
        var urlJsonDashboardStatus = "{{ route('get.json.dashboard.status') }}";
        var timeoutJsonDashboardStatus = {{ config('pigarden.timeout_json_dashboard_status') }};
    </script>
    <script src="{{ asset('js/backend.js') }}?v={{ @filemtime(public_path('js/backend.js')) }}"></script>
    <script>
    $(document).ready(function(){

        $('.btn-zone, .btn-zone-open-in, .btn-zone-open-in-cancel').click(function(e){
            var btn = $(this);
            var id;
            if(btn.hasClass('btn-zone-open-in') || btn.hasClass('btn-zone-open-in-cancel')){
                id = $(btn.parents('.btn-group-zone').find('.btn-zone')).prop('id').replace('btn-zone-', '');
            } else {
                id = $(btn).prop('id').replace('btn-zone-', '');
            }

            var url = btn.attr('href');
            if((url.indexOf('/play/')>=0 || url.indexOf('/play_in/')>=0 ) && $($('.force_open').get(0)).prop('checked')){
                url = url + '/force';
            }
            sendPigardenCommand(url, {
                beforeSend: function(jqXHR) {
                    $('#box-zone-'+id).append('<div class="overlay"><i class="fa fa-refresh fa-spin"></i></div>');
                },
                success: function (data, textStatus, jqXHR) {
                    console.log(data);
                    updateZones(data);
                    updateNotify(data);
                },
                error: function( jqXHR, textStatus, errorThrown ){
                    callBackAjaxError(jqXHR, textStatus, errorThrown);
                },
                complete: function(jqXHR, textStatus){
                    $('#box-zone-'+id+' .overlay').remove();
                    // vedi dashboard.blade.php: forza subito la lettura dello
                    // stato reale, senza aspettare il poll da 20 secondi
                    refreshStatusNow();
                }
            });

            e.preventDefault();
        });

        $('input.icheck').each(function(){
            var self = $(this),
            label = self.next(),
            label_text = label.text();

            label.remove();
            self.iCheck({
                checkboxClass: 'icheckbox_line-blue',
                radioClass: 'iradio_line-blue',
                insert: '<div class="icheck_line-icon"></div>' + label_text
            });
        });

        // Il salvataggio puo' durare diversi secondi: niente doppio invio
        $('#cron-save').closest('form').on('submit', function(){
            $('#cron-save').prop('disabled', true).find('i').attr('class', 'fa fa-refresh fa-spin');
        });

        // Elimina una schedulazione
        $('.open-cron-delete, .close-cron-delete').click(callBackDeleteCronSchedule);
        function callBackDeleteCronSchedule(e){
            if(confirm("Confermi l'eliminazione")){
                var self = $(this);
                var type = self.hasClass('open-cron-delete') ? 'open' : 'close';
                var id = self.attr('id').replace(type+'-cron-delete-','');
                $('#'+type+'-row-'+id).fadeOut(function(){
                    $(this).remove();
                    cronShowHideTableFoot($('#table-'+type+'-cron'));
                });
            }
            e.preventDefault();
        }

        // Abilita / disabilita una schedulazione
        $(".switch-cron-item").bootstrapSwitch({
            onSwitchChange: callBackEnableDisableCron
        });
        function callBackEnableDisableCron(event, state){
            var check = $(event.target);
            var row = check.data('cronrow');
            var type = check.data('crontype');
            updateCronItemText(type, row);
            //alert('type:' + type + ' row:' + row + ' state:' +  state);
        }

        // Il tema CoreUI avvolge il contenuto in <div class="container-fluid animated fadeIn">:
        // l'animazione (animation-fill-mode: both su opacity) crea un stacking context,
        // quindi lo z-index 1050 del modale vale solo dentro quel contenitore. Il backdrop
        // (z-index 1040, figlio di <body>) finisce sopra tutto il sottoalbero e copre il
        // modale: si vede ma non si puo' cliccare nulla. Spostandolo in <body> il modale
        // torna nello stesso stacking context del backdrop e riprende a ricevere i click.
        $('#cronModal').appendTo('body');

        // Prepara i campi nella finestra di editing schedulazione
        $('#cronModal').on('show.bs.modal', function (event) {
            var button = $(event.relatedTarget);
            var row = button.data('cronrow');
            var type = button.data('crontype');
            var min;
            var hour;
            var dom;
            var month;
            var dow;

            if(row !== ""){
                min = $('#'+type+'-min-'+row).val().split(',');
                hour = $('#'+type+'-hour-'+row).val().split(',');
                dom = $('#'+type+'-dom-'+row).val().split(',');
                month = $('#'+type+'-month-'+row).val().split(',');
                dow = $('#'+type+'-dow-'+row).val().split(',');
            } else {
                min = ['min-1'];
                hour = ['hour-22'];
                dom = ['dom-*'];
                month = ['month-*'];
                dow = ['dow-*'];
            }

            // If necessary, you could initiate an AJAX request here (and then do the updating in a callback).
            // Update the modal's content. We'll use jQuery here, but you could use a data binding library or other methods instead.
            var modal = $(this);
            modal.find('.modal-body input[name="cron-type"]').val(type);
            modal.find('.modal-body input[name="cron-row"]').val(row);

            $.each({'min': min, 'hour': hour, 'dom': dom, 'month': month, 'dow': dow}, function(i, v){
                $.each($('#cron-'+i+' option'), function(io, o){
                    $(o).prop('selected', ($.inArray($(o).val(), v) >= 0 ? true : false) );
                });
            });

            // dropdownParent ancora il dropdown al modale: di default select2 lo
            // appende a <body>, dove finirebbe dietro al modale (backdrop 1040,
            // modale 1050) e il focus verrebbe rubato dal modale stesso.
            $('#cron-min, #cron-hour, #cron-dom, #cron-month, #cron-dow').select2({
                dropdownParent: $('#cronModal'),
                width: '100%'
            });

        });

        // Conferma l'edit di una schedulazione
        $("#cron-modal-confirm").click(function(){
            var type = $('#cronModal input[name="cron-type"]').val();
            var row = $('#cronModal input[name="cron-row"]').val();
            if(row == ""){
                var ids = $('.'+type+'-row').map(function(){return parseInt($(this).data('cronrow')) });
                var row = ids.length > 0 ? Math.max.apply(null, ids)+1 : 0;
                $('#table-'+type+'-cron tbody').append(
                    '<tr id="'+type+'-row-'+row+'" class="'+type+'-row" data-cronrow="'+row+'">' +
                        '<td class="tools">' +
                            '<div class="wrp-switch-cron-item">' +
                                '<input class="switch-cron-item" id="'+type+'-enable-'+row+'" data-crontype="'+type+'" data-cronrow="'+row+'" name="'+type+'['+row+'][enable]" type="checkbox" value="1">' +
                            '</div>' +
                            '<div class="overlay-disabled-cron"></div>' +
                            '<ul class="cron-item-text"></ul>' +
                            '<input id="'+type+'-min-'+row+'" name="'+type+'['+row+'][min]" type="hidden" value="">' +
                            '<input id="'+type+'-hour-'+row+'" name="'+type+'['+row+'][hour]" type="hidden" value="">' +
                            '<input id="'+type+'-dom-'+row+'" name="'+type+'['+row+'][dom]" type="hidden" value="dom-*">' +
                            '<input id="'+type+'-month-'+row+'" name="'+type+'['+row+'][month]" type="hidden" value="">' +
                            '<input id="'+type+'-dow-'+row+'" name="'+type+'['+row+'][dow]" type="hidden" value="">' +
                            '<div class="tools-wrp">' +
                                '<a href="#" class="'+type+'-cron-modify" id="'+type+'-cron-modify-'+row+'" data-toggle="modal" data-target="#cronModal" data-crontype="'+type+'" data-cronrow="'+row+'">' +
                                    '<i class="fa fa-pencil" aria-hidden="true"></i>' +
                                '</a>' +
                                '<a href="#" class="'+type+'-cron-delete" id="'+type+'-cron-delete-'+row+'">' +
                                    '<i class="fa fa-trash" aria-hidden="true"></i>' +
                                '</a>' +
                            '</div>' +
                        '</td>' +
                    '</tr>'
                );
                $('#'+type+'-row-'+row+' .'+type+'-cron-delete').click(callBackDeleteCronSchedule);
                $('#'+type+'-row-'+row+' .switch-cron-item').bootstrapSwitch({
                    onSwitchChange: callBackEnableDisableCron
                });
            }
            $('#'+type+'-min-'+row).val( ($('#cron-min').val() ? $('#cron-min').val().join(',') : 'min-1') );
            $('#'+type+'-hour-'+row).val( ($('#cron-hour').val() ? $('#cron-hour').val().join(',') : 'hour-*') );
            $('#'+type+'-dom-'+row).val( ($('#cron-dom').val() ? $('#cron-dom').val().join(',') : 'dom-*') );
            $('#'+type+'-month-'+row).val( ($('#cron-month').val() ? $('#cron-month').val().join(',') : 'month-*') );
            $('#'+type+'-dow-'+row).val( ($('#cron-dow').val() ? $('#cron-dow').val().join(',') : 'dow-*') );

            updateCronItemText(type, row);
            cronShowHideTableFoot($('#table-'+type+'-cron'));

            $("#cronModal").modal('hide');
        });

        // Visualizza la descrizione di ogni schedulazioni
        $(".open-row, .close-row").each(function(i,o){
            var type = $(o).hasClass('open-row') ? 'open' : 'close';
            var row = $(o).attr('id').replace(type+'-row-','');
            updateCronItemText(type, row);
        });

        $('.table-cron').each(function(i,o){
            cronShowHideTableFoot(o);
        });

    });

    // Mostra o nasconde il footer della tabella di schedulazione
    function cronShowHideTableFoot(table){
        if($(table).find('tbody tr').length > 0){
            $(table).find('tfoot').hide();
        }else{
            $(table).find('tfoot').show();
        }
    }

    function updateCronItemText(type, row) {
        var min = $('#'+type+'-min-'+row).val().split(',');
        var hour = $('#'+type+'-hour-'+row).val().split(',');
        var dom = $('#'+type+'-dom-'+row).val().split(',');
        var month = $('#'+type+'-month-'+row).val().split(',');
        var dow = $('#'+type+'-dow-'+row).val().split(',');
        var enable = $('#'+type+'-enable-'+row).is(':checked');
        var html = '';

        $.each({'min': min, 'hour': hour, 'dom': dom, 'month': month, 'dow': dow}, function(i, v){
            $.each(v, function(ia, va){
                html += '<li class="'+i+'">'+$('#cron-'+i+' option[value="'+va+'"]').text()+'</li>';
                if (va == i+'-*'){
                    return false;
                }
            });
        });

        $("#"+type+"-row-"+row+" td .cron-item-text").html(html);
        if(enable){
            $("#"+type+"-row-"+row+" .overlay-disabled-cron").hide();
        } else {
            $("#"+type+"-row-"+row+" .overlay-disabled-cron").show();
        }
    }

    </script>
@endsection
