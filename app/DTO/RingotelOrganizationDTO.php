<?php
namespace App\DTO;

class RingotelOrganizationDTO
{
    public $created;
    public $domain;
    public $name;
    public $options;
    public $packageid;
    public $id;
    public $region;
    public $params;
    public $status;

    public function __construct(array $data)
    {
        if (! isset($data['id'], $data['name'], $data['domain'], $data['packageid'], $data['region'])) {
            throw new \UnexpectedValueException(__('Ringotel returned incomplete organization details.'));
        }

        $this->created = $data['created'] ?? null;
        $this->domain = $data['domain'];
        $this->name = $data['name'];
        $this->options = $data['options'] ?? [];
        $this->packageid = $data['packageid'];
        $this->id = $data['id'];
        $this->region = $data['region'];
        $this->params = $data['params'] ?? [];
        $this->status = $data['status'] ?? null;
    }

    public static function fromArray(array $data)
    {
        return new self($data);
    }

    public function __toString()
    {
        return json_encode(get_object_vars($this));
    }
}
