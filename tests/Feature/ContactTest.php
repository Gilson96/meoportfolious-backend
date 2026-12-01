<?php

use App\Mail\ContactMessage;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    config(['mail.contact_to' => 'owner@example.com']);
});

test('a message from the contact desk is mailed to the owner, replying to the visitor', function () {
    $this->postJson('/api/contact', [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'message' => "Hi! I'd love to work with you.",
    ])->assertNoContent();

    Mail::assertSent(ContactMessage::class, function (ContactMessage $mail) {
        return $mail->hasTo('owner@example.com')
            && $mail->hasReplyTo('ada@example.com', 'Ada Lovelace')
            && $mail->body === "Hi! I'd love to work with you.";
    });
});

test('the mail text keeps the visitor message as typed', function () {
    $mail = new ContactMessage('Ada', 'ada@example.com', "Let's talk <soon> & often");

    $mail->assertSeeInText("Let's talk <soon> & often");
    $mail->assertSeeInText('ada@example.com');
});

test('the contact form rejects missing or invalid fields', function (array $payload, string $field) {
    $this->postJson('/api/contact', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    Mail::assertNothingSent();
})->with([
    'no name' => [['email' => 'ada@example.com', 'message' => 'Hello there'], 'name'],
    'bad email' => [['name' => 'Ada', 'email' => 'not-an-email', 'message' => 'Hello there'], 'email'],
    'no message' => [['name' => 'Ada', 'email' => 'ada@example.com'], 'message'],
]);

test('a filled honeypot looks like a send but mails nothing', function () {
    $this->postJson('/api/contact', [
        'name' => 'Bot',
        'email' => 'bot@example.com',
        'message' => 'Buy now',
        'website' => 'https://spam.example.com',
    ])->assertNoContent();

    Mail::assertNothingSent();
});

test('the contact form is unavailable until a recipient is configured', function () {
    config(['mail.contact_to' => null]);

    $this->postJson('/api/contact', [
        'name' => 'Ada',
        'email' => 'ada@example.com',
        'message' => 'Hello there',
    ])->assertServiceUnavailable();

    Mail::assertNothingSent();
});

test('the contact form is rate limited', function () {
    $payload = ['name' => 'Ada', 'email' => 'ada@example.com', 'message' => 'Hello there'];

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/contact', $payload)->assertNoContent();
    }

    $this->postJson('/api/contact', $payload)->assertTooManyRequests();
});
