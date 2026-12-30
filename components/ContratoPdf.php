<?php

namespace app\components;

use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\Options;

/** Dibuja filas directamente para evitar materializar miles de nodos HTML en Dompdf. */
final class ContratoPdf
{
    private const MARGEN = 24;
    private const COLOR = [0.42, 0.12, 0.24];
    private Canvas $canvas;
    private string $fuente;
    private string $negrita;
    private float $ancho;
    private float $y;

    public function __construct(private readonly array $titulos)
    {
        $pdf = new Dompdf(new Options([
            'defaultPaperSize' => 'letter',
            'defaultPaperOrientation' => 'landscape',
            'isRemoteEnabled' => false,
        ]));
        $this->canvas = $pdf->getCanvas();
        $this->fuente = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $this->negrita = $pdf->getFontMetrics()->getFont('DejaVu Sans', 'bold');
        $this->ancho = ($this->canvas->get_width() - 2 * self::MARGEN) / count($titulos);
        $this->encabezado();
    }

    private function encabezado(): void
    {
        $this->canvas->text(self::MARGEN, 16, 'Reporte de contratos', $this->negrita, 14, self::COLOR);
        $this->y = 44;
        $this->fila($this->titulos, true);
    }

    /** Ajustar también códigos y palabras largas sin espacios. */
    private function lineas(string $texto, string $fuente): array
    {
        $lineas = [];
        $actual = '';
        foreach (preg_split('/\s+/u', trim($texto)) as $palabra) {
            $unida = $actual === '' ? $palabra : "$actual $palabra";
            if ($this->canvas->get_text_width($unida, $fuente, 8) <= $this->ancho - 8) {
                $actual = $unida;
                continue;
            }
            if ($actual !== '') {
                $lineas[] = $actual;
            }
            $actual = '';
            foreach (mb_str_split($palabra) as $letra) {
                if ($this->canvas->get_text_width($actual . $letra, $fuente, 8) > $this->ancho - 8) {
                    $lineas[] = $actual;
                    $actual = '';
                }
                $actual .= $letra;
            }
        }
        $lineas[] = $actual;
        return $lineas;
    }

    public function fila(array $valores, bool $cabecera = false): void
    {
        $fuente = $cabecera ? $this->negrita : $this->fuente;
        $celdas = array_map(fn($v) => $this->lineas((string) $v, $fuente), $valores);
        $alto = 8 + 11 * max(array_map('count', $celdas));
        if (!$cabecera && $this->y + $alto > $this->canvas->get_height() - self::MARGEN) {
            $this->canvas->new_page();
            $this->encabezado();
        }
        $x = self::MARGEN;
        foreach ($celdas as $lineas) {
            if ($cabecera) {
                $this->canvas->filled_rectangle($x, $this->y, $this->ancho, $alto, self::COLOR);
            } else {
                $this->canvas->rectangle($x, $this->y, $this->ancho, $alto, [0.75, 0.75, 0.75], 0.4);
            }
            foreach ($lineas as $i => $texto) {
                $this->canvas->text($x + 4, $this->y + 4 + 11 * $i, $texto, $fuente, 8,
                    $cabecera ? [1, 1, 1] : [0, 0, 0]);
            }
            $x += $this->ancho;
        }
        $this->y += $alto;
    }

    public function contenido(): string
    {
        return $this->canvas->output();
    }
}
