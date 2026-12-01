@extends('errors.layout')
@section('code', '429')
@section('title', __('errors.429_title'))
@php
    $wait = (int) ($exception?->getHeaders()['Retry-After'] ?? 60);
    $time = $wait >= 60 ? trans_choice('ui.minutes', (int) ceil($wait / 60)) : __('ui.seconds', ['count' => $wait]);
@endphp
@section('message', __('ui.throttled', ['time' => $time]))
