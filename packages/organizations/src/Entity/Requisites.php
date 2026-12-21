<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
class Requisites
{
    #[ORM\Column(length: 255)]
    private string $name = '';

    #[ORM\Column(length: 12)]
    private string $inn = '';

    #[ORM\Column(length: 9, nullable: true)]
    private ?string $kpp = null;

    #[ORM\Column(length: 15, nullable: true)]
    private ?string $ogrn = null;

    #[ORM\Column(length: 8, nullable: true)]
    private ?string $okved = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $address = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $director = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $directorPost = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $accountant = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $bankName = null;

    #[ORM\Column(length: 9, nullable: true)]
    private ?string $bankBik = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $bankAccount = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $bankCorrespondent = null;

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getInn(): string
    {
        return $this->inn;
    }

    public function setInn(string $inn): self
    {
        $this->inn = $inn;

        return $this;
    }

    public function getKpp(): ?string
    {
        return $this->kpp;
    }

    public function setKpp(?string $kpp): self
    {
        $this->kpp = $kpp;

        return $this;
    }

    public function getOgrn(): ?string
    {
        return $this->ogrn;
    }

    public function setOgrn(?string $ogrn): self
    {
        $this->ogrn = $ogrn;

        return $this;
    }

    public function getOkved(): ?string
    {
        return $this->okved;
    }

    public function setOkved(?string $okved): self
    {
        $this->okved = $okved;

        return $this;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): self
    {
        $this->address = $address;

        return $this;
    }

    public function getDirector(): ?string
    {
        return $this->director;
    }

    public function setDirector(?string $director): self
    {
        $this->director = $director;

        return $this;
    }

    public function getDirectorPost(): ?string
    {
        return $this->directorPost;
    }

    public function setDirectorPost(?string $post): self
    {
        $this->directorPost = $post;

        return $this;
    }

    public function getAccountant(): ?string
    {
        return $this->accountant;
    }

    public function setAccountant(?string $accountant): self
    {
        $this->accountant = $accountant;

        return $this;
    }

    public function getBankName(): ?string
    {
        return $this->bankName;
    }

    public function setBankName(?string $name): self
    {
        $this->bankName = $name;

        return $this;
    }

    public function getBankBik(): ?string
    {
        return $this->bankBik;
    }

    public function setBankBik(?string $bik): self
    {
        $this->bankBik = $bik;

        return $this;
    }

    public function getBankAccount(): ?string
    {
        return $this->bankAccount;
    }

    public function setBankAccount(?string $account): self
    {
        $this->bankAccount = $account;

        return $this;
    }

    public function getBankCorrespondent(): ?string
    {
        return $this->bankCorrespondent;
    }

    public function setBankCorrespondent(?string $account): self
    {
        $this->bankCorrespondent = $account;

        return $this;
    }

    public function copy(): self
    {
        return (new self())
            ->setName($this->name)
            ->setInn($this->inn)
            ->setKpp($this->kpp)
            ->setOgrn($this->ogrn)
            ->setOkved($this->okved)
            ->setAddress($this->address)
            ->setDirector($this->director)
            ->setDirectorPost($this->directorPost)
            ->setAccountant($this->accountant)
            ->setBankName($this->bankName)
            ->setBankBik($this->bankBik)
            ->setBankAccount($this->bankAccount)
            ->setBankCorrespondent($this->bankCorrespondent);
    }
}
