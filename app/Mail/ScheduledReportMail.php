<?php

namespace App\Mail;

use App\Models\Report\ReportSchedule;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * A scheduled report: headline numbers and definitions in the message, all
 * rows in the attached CSV.
 */
class ScheduledReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public const TITLES = [
        'time' => 'Time',
        'tasks' => 'Tasks',
        'estimates' => 'Estimate vs actual',
        'recurring' => 'Recurring tasks',
        'meetings' => 'Meeting effectiveness',
        'milestones' => 'Milestone delays',
    ];

    /**
     * @param  array<string, mixed>  $data  the report as returned by ReportService
     */
    public function __construct(
        public ReportSchedule $schedule,
        public array $data,
        public string $csv,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "{$this->schedule->name}: {$this->title()} report, {$this->data['filters']['from']} to {$this->data['filters']['to']}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.reports.scheduled',
            with: [
                'title' => $this->title(),
                'totals' => collect($this->data['totals'])
                    ->reject(fn ($value) => is_array($value))
                    ->mapWithKeys(fn ($value, $key) => [Str::of($key)->replace('_', ' ')->ucfirst()->toString() => $value ?? '—'])
                    ->all(),
                'definitions' => $this->data['definitions'] ?? [],
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $name = "report-{$this->schedule->report}-{$this->data['filters']['from']}-to-{$this->data['filters']['to']}.csv";

        return [Attachment::fromData(fn () => $this->csv, $name)->withMime('text/csv')];
    }

    private function title(): string
    {
        return self::TITLES[$this->schedule->report] ?? ucfirst($this->schedule->report);
    }
}
