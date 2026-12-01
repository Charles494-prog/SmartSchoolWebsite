@foreach(($weekOff ?? collect()) as $off)
    <x-alert type="info" class="mb-4">No classes {{ \App\Services\AcademicCalendar::range($off->starts_on, $off->ends_on) }}: {{ $off->title }}</x-alert>
@endforeach
