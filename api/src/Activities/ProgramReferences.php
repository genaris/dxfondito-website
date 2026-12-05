<?php

declare(strict_types=1);

namespace DxFondito\Activities;

use DxFondito\Http\HttpException;

/**
 * The references of an activity in the programs of parks, squares and lakes (FR-ACT-9). An activity can have more
 * than one reference in a program, such as a park in a different park.
 */
final class ProgramReferences
{
    public const NONE = ['POTA' => [], 'LLOTA' => [], 'PPER' => []];

    // PPER uses the POTA reference of a park, and the references of LdA for the squares: AR-5000 and higher.
    private const FORMS = [
        'POTA' => '/^[A-Z]{2}-[0-9]{4,5}$/D',
        'LLOTA' => '/^LL[A-Z]{2}-[0-9]{4,5}$/D',
        'PPER' => '/^[A-Z]{2}-[0-9]{4,5}$/D',
    ];

    /**
     * The references from the values of the browser.
     *
     * @return array<string, list<string>> All programs, in the order of NONE.
     * @throws HttpException 422 for an unknown program or an incorrect reference.
     */
    public static function check(mixed $values): array
    {
        if (!is_array($values) || array_diff_key($values, self::NONE) !== []) {
            throw new HttpException(422, 'The references of the programs are not valid');
        }

        $references = self::NONE;
        foreach ($values as $program => $codes) {
            foreach (is_array($codes) ? $codes : [$codes] as $code) {
                $code = is_string($code) ? strtoupper(trim($code)) : '';
                if (preg_match(self::FORMS[$program], $code) !== 1) {
                    throw new HttpException(422, 'A ' . $program . ' reference is not valid');
                }
                if (!in_array($code, $references[$program], true)) {
                    $references[$program][] = $code;
                }
            }
        }

        return $references;
    }

    /**
     * The references as texts, for the record of actions.
     *
     * @param array<string, list<string>> $references
     * @return array<string, string|null>
     */
    public static function texts(array $references): array
    {
        return array_map(static fn (array $codes): ?string => $codes === [] ? null : implode(', ', $codes), $references);
    }
}
