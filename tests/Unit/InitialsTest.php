<?php

namespace Tests\Unit;

use App\Support\Initials;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InitialsTest extends TestCase
{
    /**
     * @return array<string, array{?string, string}>
     */
    public static function names(): array
    {
        return [
            'two Arabic words stay apart' => ['فاطمة علي', "ف\u{200C}ع"],
            'one Arabic word' => ['نورة', "ن\u{200C}و"],
            'the article does not count' => ['مقهى السيف', "م\u{200C}س"],
            'a short word that starts like the article' => ['الي', "ا\u{200C}ل"],
            'two Latin words' => ['Seef cafe', 'SC'],
            'one Latin word' => ['Noor', 'N'],
            'Arabic first, Latin second' => ['إدارة T3al', "إ\u{200C}د"],
            'Latin first, Arabic second' => ['T3al إدارة', 'T'],
            'extra spaces' => ['  Sara   Ahmed  ', 'SA'],
            'nothing' => ['', '?'],
            'no name at all' => [null, '?'],
        ];
    }

    #[DataProvider('names')]
    public function test_the_letters_stand_for_the_name(?string $name, string $letters): void
    {
        $this->assertSame($letters, Initials::of($name));
    }
}
