<?php
namespace App\Service;

use App\Exception\NotFoundException;
use App\Model\Person;
use Hyperf\Database\Exception\QueryException;
use Ramsey\Uuid\Uuid;
use Hyperf\DbConnection\Db;
use App\Exception\UniqueException;
use Hyperf\Context\ApplicationContext;
class PersonService
{   
    private $redisClient;
    private $personQueue;

    public function __construct(PersonQueueService $personQueue)
    {   
        $container = ApplicationContext::getContainer();
        $this->redisClient = $container->get(\Redis::class);

        $this->personQueue = $personQueue;
    }

    /**
     * Reserva o apelido e grava o cache da pessoa numa única ida ao Redis.
     * SET NX garante unicidade atômica entre as duas instâncias da API.
     * KEYS[1] = apelido, KEYS[2] = person.{id}, ARGV[1] = json.
     */
    private const CREATE_SCRIPT = <<<'LUA'
if redis.call('SET', KEYS[1], '1', 'NX') then
    redis.call('SET', KEYS[2], ARGV[1])
    return 1
end
return 0
LUA;

    public function createPerson(array $data)
    {
        $data = ['id' => Uuid::uuid4()->toString()] + $data;

        $created = $this->redisClient->eval(
            self::CREATE_SCRIPT,
            [$data['apelido'], 'person.' . $data['id'], json_encode($data)],
            2
        );
        if (! $created) {
            throw new UniqueException("Unique nick violation");
        }

        //queue
        $this->personQueue->push($data);

        return $data;
    }

    public function getPerson(String $id)
    {   
        $personCached =$this->redisClient->get('person.' . $id);
        if ($personCached) {
            return json_decode($personCached);
        }
        
        throw new NotFoundException("Not Found");
    }

    public function searchPerson(String $term)
    {   
        $result = Db::select("select id, apelido, nascimento, stack from person where searchable like ? limit 50;", ['%' . $term . '%']);
        foreach ($result as $person) {
            if ($person->stack) {
                $person->stack = json_decode($person->stack);
            }
        }
        
        return $result;
    }

    public function countPerson()
    {
        $count = Db::table('person')->count();
        return $count;
    }
}