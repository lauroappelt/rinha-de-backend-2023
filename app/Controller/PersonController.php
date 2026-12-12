<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exception\NotFoundException;
use App\Exception\UniqueException;
use Hyperf\HttpServer\Contract\ResponseInterface;
use App\Service\PersonService;
use Hyperf\HttpServer\Contract\RequestInterface;

class PersonController extends AbstractController
{
    private $personService;

    public function __construct(PersonService $personService)
    {
        $this->personService = $personService;
    }

    public function createPerson(RequestInterface $request, ResponseInterface $response)
    {
        $data = $request->all();

        $apelido = $data['apelido'] ?? null;
        $nome = $data['nome'] ?? null;
        $nascimento = $data['nascimento'] ?? null;
        $stack = $data['stack'] ?? null;

        // campos obrigatórios ausentes/nulos => 422
        if ($apelido === null || $nome === null || $nascimento === null) {
            return $response->withStatus(422);
        }

        // tipos errados => 400
        if (! is_string($apelido) || ! is_string($nome) || ! is_string($nascimento)
            || ($stack !== null && ! is_array($stack))) {
            return $response->withStatus(400);
        }

        if ($stack !== null) {
            foreach ($stack as $item) {
                if (! is_string($item)) {
                    return $response->withStatus(400);
                }
                if ($item === '' || mb_strlen($item) > 32) {
                    return $response->withStatus(422);
                }
            }
        }

        if ($apelido === '' || $nome === '' || mb_strlen($apelido) > 32 || mb_strlen($nome) > 100
            || ! self::isValidDate($nascimento)) {
            return $response->withStatus(422);
        }

        try {
            $person = $this->personService->createPerson([
                'apelido' => $apelido,
                'nome' => $nome,
                'nascimento' => $nascimento,
                'stack' => $stack,
            ]);
        } catch (UniqueException $exception) {
            return $response->withStatus(422);
        }

        return $response->withHeader('Location', '/pessoas/' . $person['id'])->withStatus(201)->json($person);
    }

    private static function isValidDate(string $date): bool
    {
        if (strlen($date) !== 10 || $date[4] !== '-' || $date[7] !== '-') {
            return false;
        }
        [$y, $m, $d] = explode('-', $date);
        return ctype_digit($y) && ctype_digit($m) && ctype_digit($d) && checkdate((int) $m, (int) $d, (int) $y);
    }

    public function getPerson(RequestInterface $request, ResponseInterface $response)
    {
        try {
            $person = $this->personService->getPerson($request->route('id'));
            return $response->json($person);
        } catch (NotFoundException $exception) {
            return $response->withStatus(404);
        }
    }

    public function searchPerson(RequestInterface $request, ResponseInterface $response)
    {
        $term = $request->input('t');
        if ($term == null) {
            return $response->withStatus(400);
        }

        $persons = $this->personService->searchPerson($term);
        return $response->json($persons)->withStatus(200);
    }

    public function countPerson(RequestInterface $request, ResponseInterface $response)
    {
        sleep(5); // make sure the queue has a chance to finish processing
        $count = $this->personService->countPerson();
        return $count;
    }
}
