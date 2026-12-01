@extends('errors.layout')
@section('code', '403')
@section('title', __('errors.403_title'))
@section('message', ($exception?->getMessage() ?: '') !== '' && $exception->getMessage() !== 'Forbidden' && $exception->getMessage() !== 'This action is unauthorized.' ? $exception->getMessage() : __('errors.403_message'))
