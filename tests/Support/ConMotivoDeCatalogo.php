<?php

namespace Tests\Support;

/**
 * Editar o eliminar una cuenta del catálogo (PUT/DELETE /catalogo/{id}) exige un motivo desde que la acción
 * `catalogo.cuenta` se instrumentó en la bitácora. Las pruebas antiguas de integridad del catálogo no verifican el
 * motivo: solo lo agregan para seguir ejercitando la regla que sí prueban. La prueba del motivo vive en
 * CatalogoCuentaBitacoraTest, que NO usa este trait.
 */
trait ConMotivoDeCatalogo
{
    private function conMotivoDeCatalogo(string $uri, array $data): array
    {
        if (str_starts_with($uri, '/catalogo/') && ! array_key_exists('motivo', $data)) {
            $data['motivo'] = 'Motivo de prueba del catálogo';
        }

        return $data;
    }

    public function put($uri, array $data = [], array $headers = [])
    {
        return parent::put($uri, $this->conMotivoDeCatalogo($uri, $data), $headers);
    }

    public function putJson($uri, array $data = [], array $headers = [], $options = 0)
    {
        return parent::putJson($uri, $this->conMotivoDeCatalogo($uri, $data), $headers, $options);
    }

    public function delete($uri, array $data = [], array $headers = [])
    {
        return parent::delete($uri, $this->conMotivoDeCatalogo($uri, $data), $headers);
    }

    public function deleteJson($uri, array $data = [], array $headers = [], $options = 0)
    {
        return parent::deleteJson($uri, $this->conMotivoDeCatalogo($uri, $data), $headers, $options);
    }
}
