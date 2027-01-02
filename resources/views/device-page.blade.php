@extends('layouts.librenmsv1')
@section('title', __('Maintenance'))
@section('content')
    <x-device.page :device="$device" :subtitle="__('Maintenance')">
        @include('maint::device-maintenance', $data)
    </x-device.page>
@endsection
