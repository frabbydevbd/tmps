<?php

use Illuminate\Support\Facades\Http;

function extractVariables($content): array
{
   preg_match_all('/{{(.*?)}}/', $content, $matches);
   return array_unique($matches[1]);
}

function smsVariables()
{
   return [
      'lead_name',
      'lead_phone',
      'lead_email',
      'course_name',
      'course_fee',
      'event_name',
      'schedule_name',
      'date',
      'time',
      'location',
      'location_link',
      'employee_name',
      'employee_number',
      'employee_email',
      'concern_name',
   ];
}

function smsVariableInfo()
{
   return [
      'lead_name' => [
         'label' => "Lead Name",
         'value' => 'lead_name',
         'is_system' => true,
      ],
      'lead_phone' => [
         'label' => "Lead Phone",
         'value' => 'lead_phone',
         'is_system' => true,
      ],
      'lead_email' => [
         'label' => "Lead Email",
         'value' => 'lead_email',
         'is_system' => true,
      ],
      'course_name' => [
         'label' => "Course Name",
         'value' => 'course_name',
         'is_system' => false,
      ],
      'course_fee' => [
         'label' => "Course Fee",
         'value' => 'course_fee',
         'is_system' => false,
      ],
      'event_name' => [
         'label' => "Event Name",
         'value' => 'event_name',
         'is_system' => false,
      ],
      'schedule_name' => [
         'label' => "Schedule Name",
         'value' => 'schedule_name',
         'is_system' => false,
      ],
      'date' => [
         'label' => "Date",
         'value' => 'date',
         'is_system' => false,
      ],
      'time' => [
         'label' => "Time",
         'value' => 'time',
         'is_system' => false,
      ],
      'location' => [
         'label' => "Location",
         'value' => 'location',
         'is_system' => false,
      ],
      'location_link' => [
         'label' => "Location Link",
         'value' => 'location_link',
         'is_system' => false,
      ],
      'employee_name' => [
         'label' => "Employee Name",
         'value' => 'employee_name',
         'is_system' => true,
      ],
      'employee_number' => [
         'label' => "Employee Number",
         'value' => 'employee_number',
         'is_system' => true,
      ],
      'employee_email' => [
         'label' => "Employee Email",
         'value' => 'employee_email',
         'is_system' => true,
      ],
      'concern_name' => [
         'label' => "Concern Name",
         'value' => 'concern_name',
         'is_system' => false,
      ],
   ];
}

function smsContentRender(string $template, array $data = []): string
{
   $template = parseSMSConditionals($template, $data);
   $template = replaceSMSVariables($template, $data);
   return trim($template);
}

function parseSMSConditionals(string $text, array $data): string
{
   return preg_replace_callback(
      '/{{#if (.*?)}}(.*?){{\/if}}/s',
      function ($matches) use ($data) {
         $key = trim($matches[1]);
         $content = $matches[2];
         $value = $data[$key] ?? null;
         if (!empty($value)) {
            return $content;
         }
         return '';
      },
      $text
   );
}

function replaceSMSVariables(string $text, array $data): string
{
   foreach ($data as $key => $value) {
      if (is_array($value) || is_object($value)) {
         continue;
      }
      $text = str_replace('{{' . $key . '}}', $value, $text);
   }
   return $text;
}


function sendSMS(string $contact, string $msg)
{
   $content = nl2br($msg);
   $remove = array("\n", "\r\n", "\r", "<p>", "</p>", "<h1>", "</h1>", "<br>", "<br />", "<br/>");
   $content = str_replace($remove, " ", $content);
   $credentials = config('sms.sms');
   $response = Http::connectTimeout(5)->timeout(15)->post(config('sms.url') . 'SendSMS', [
      ...$credentials,
      'mobileNumbers' => ltrim($contact, "+"),
      'message' => $content,
      'is_Unicode' => isUnicode($msg),
   ]);

   return json_decode($response, true);
}

function isUnicode($massage)
{
   if (preg_match('/[^\x20-\x7E]/u', $massage)) {
      return true;
   }
   return false;
}
