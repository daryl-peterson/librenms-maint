@extends('layouts.librenmsv1')
@section('title', __('Customer subscriptions'))
@section('content')
@include('maint::settings-styles')
<section class="panel panel-default maint-settings" style="max-width:970px">
    <div class="panel-heading">@include('maint::navigation', ['current' => 'maint.subscribers'])</div>
    <div class="panel-body">
        <h1 class="h4">{{ __('Customer subscriptions') }}</h1>
        <p>{{ __('Subscribers receive enabled customer events for all public notices. Removing a subscription leaves explicit recipients on individual notices unchanged.') }}
            <a href="{{ route('maint.automation') }}">{{ __('Notification settings') }}</a>
        </p>
        @if (isset($errors) && $errors->any())<p class="alert alert-danger">{{ $errors->first() }}</p>@endif
        <form class="form-inline" method="post" action="{{ route('maint.subscribers') }}">
            @csrf
            <label>{{ __('Email') }} <input type="email" class="form-control" name="email" maxlength="254" required></label>
            <label><input type="checkbox" required value="1" name="consent"> {{ __('Customer opted in to all public notices') }}</label>
            <button class="btn btn-primary" name="action" value="add">{{ __('Subscribe') }}</button>
        </form>
        <table class="table table-striped" style="margin-top:15px">
            <thead><tr><th>{{ __('Email') }}</th><th>{{ __('Subscribed') }}</th><th>{{ __('Actions') }}</th></tr></thead>
            <tbody>
                @forelse ($subscribers as $subscriber)
                    <tr><td>{{ $subscriber->email }}</td><td data-label="{{ __('Subscribed') }}">{{ $subscriber->created_at }}</td><td>
                        <form method="post" action="{{ route('maint.subscribers') }}">
                            @csrf
                            <input type="hidden" name="id" value="{{ $subscriber->id }}">
                            <button class="btn btn-danger btn-xs" name="action" value="remove">{{ __('Unsubscribe') }}</button>
                        </form>
                    </td></tr>
                @empty
                    <tr><td colspan="3">{{ __('No subscribers.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
