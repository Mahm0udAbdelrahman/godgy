@extends('dashboard.layouts.app')
@section('title', __('Add a gym for :owner', ['owner' => $owner->name]))

@section('content')
    <x-dashboard.page :title="__('Add a gym for :owner', ['owner' => $owner->name])" :parent="__('Gym owners')" :parent-url="route('Admin.gyms.show', $owner)">
        <form method="post" action="{{ route('Admin.gyms.storeGym', $owner) }}" enctype="multipart/form-data">
            @csrf
            @include('dashboard.pages.gyms._gym_fields')
            <button type="submit" class="btn btn-primary mt-4 px-4">{{ __('Save') }}</button>
        </form>
    </x-dashboard.page>
@endsection
