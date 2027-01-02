@extends('layouts.librenmsv1')
@section('title', __('Maintenance templates'))
@section('content')
@include('maint::settings-styles')
<div class="panel panel-default maint-settings">
    <div class="panel-heading">@include('maint::navigation', ['current' => 'maint.templates'])</div>
    <div class="panel-body">
        <div style="display:flex;align-items:center;flex-wrap:wrap;gap:15px;margin-bottom:15px">
            <h1 class="h4" style="margin:0">{{ __('Maintenance templates') }} <span class="badge">{{ $templates->count() }}</span></h1>
            <a class="btn btn-primary btn-sm" href="{{ route('maint.templates', ['add' => 1]) }}"
               title="{{ __('Add new template') }}" aria-label="{{ __('Add new template') }}">
                <i class="fa fa-plus" aria-hidden="true"></i>
            </a>
        </div>
        @if (isset($errors) && $errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif
        <div class="table-responsive">
            <table class="table table-striped table-hover" aria-label="{{ __('Maintenance templates') }}">
                <thead>
                    <tr>
                        <th scope="col">{{ __('Template name') }}</th>
                        <th scope="col">{{ __('Duration') }}</th>
                        <th scope="col">{{ __('Internal description') }}</th>
                        <th scope="col">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($templates as $template)
                        <tr>
                            <th scope="row">{{ $template->name }}</th>
                            <td data-label="{{ __('Duration') }}">{{ $template->minutes }} {{ __('minutes') }}</td>
                            <td data-label="{{ __('Internal description') }}" style="max-width:480px;white-space:normal;overflow-wrap:anywhere">{{ \Illuminate\Support\Str::limit($template->message, 120) }}</td>
                            <td>
                                <div style="display:flex;align-items:baseline;gap:8px;flex-wrap:wrap">
                                    <a class="btn btn-default btn-xs" href="{{ route('maint.templates', ['edit' => $template->id]) }}"
                                       title="{{ __('Edit template') }}" aria-label="{{ __('Edit template') }}">
                                        <i class="fa fa-pencil" aria-hidden="true"></i>
                                    </a>
                                    <a class="btn btn-primary btn-xs" href="{{ route('maint.items.notice', ['template' => $template->id]) }}" title="{{ __('Use template') }}"><i class="fa fa-file-text-o" aria-hidden="true"></i> {{ __('Use template') }}</a>
                                    <details>
                                        <summary class="text-danger" style="cursor:pointer">{{ __('Delete template') }}</summary>
                                        <form method="post" action="{{ route('maint.templates') }}">
                                            @csrf
                                            <input type="hidden" name="revision" value="{{ \DRP\Maint\Workflow::revision($template) }}">
                                            <input type="hidden" name="id" value="{{ $template->id }}">
                                            <label><input type="checkbox" required name="confirm" value="1"> {{ __('Confirm deletion') }}</label>
                                            <button class="btn btn-danger btn-xs" name="operation" value="delete" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fa fa-trash" aria-hidden="true"></i></button>
                                        </form>
                                    </details>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-muted">{{ __('No templates yet. Add a template to reuse a maintenance plan.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
