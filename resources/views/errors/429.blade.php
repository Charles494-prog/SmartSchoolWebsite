@extends('errors.layout')
@section('code', '429')
@section('title', 'Too many tries')
@php $wait = (int) ($exception?->getHeaders()['Retry-After'] ?? 60); @endphp
@section('message', 'To keep accounts safe, this was paused. You can try again in '.($wait >= 60 ? ceil($wait / 60).' minute'.(ceil($wait / 60) > 1 ? 's' : '') : $wait.' seconds').'. Nothing you saved was lost.')
