<?php

namespace App\Livewire;

use App\Livewire\Attributes\TypedUrl;
use Livewire\Attributes\Layout;

#[Layout('layouts.in')]
class ServiciosMapaPublicPage extends ServiciosMapaPage
{
    #[TypedUrl(as: 'piso', history: true)]
    public int $piso = 8;

    public function render()
    {
        return view('livewire.servicios-mapa-publica', parent::render()->getData());
    }

    public function boot(): void
    {
        $this->publicMode = true;
    }

    public function mount(): void
    {
        $this->publicMode = true;

        $this->search = trim((string) request()->query('search', ''));

        parent::mount();
        $this->moveToMatchingFloor();
    }

    protected function authorizeBackoffice(): void
    {
        // Public microsite actions must not require backoffice permissions.
    }
}
