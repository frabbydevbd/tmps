<x-mail::message>
# {{ $title }} report

**{{ $schedule->name }}** · {{ $data['filters']['from'] }} to {{ $data['filters']['to'] }}

<x-mail::table>
| Figure | Value |
|:-------|------:|
@foreach ($totals as $label => $value)
| {{ $label }} | {{ $value }} |
@endforeach
</x-mail::table>

Every row is in the attached CSV. The report was built with your access, so it shows only work you can see.

@if ($definitions)
**How the numbers are calculated**

@foreach ($definitions as $line)
- {{ $line }}
@endforeach
@endif

<x-mail::subcopy>
You get this email because you scheduled it in Reports. Pause or delete the schedule there to stop it.
</x-mail::subcopy>
</x-mail::message>
