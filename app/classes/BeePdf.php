<?php

use Dompdf\Cpdf;
use Dompdf\Dompdf;
use Dompdf\Exception as DomException;
use Dompdf\Options;

class BeePdf
{
	/**
	 * El contenido del PDF
	 *
	 * @var string
	 */
	private $content      = null;

	/**
	 * La fuente por defecto
	 *
	 * @var string
	 */
	private $font         = 'Helvetica'; // Nativa PDF (muy rápida)

	/**
	 * La orientación del documento PDF
	 *
	 * @var string
	 */
	private $orientation  = 'portrait';  // portrait o landscape

	/**
	 * El tamaño del documento PDF
	 *
	 * @var string
	 */
	private $size         = "A4";

	/**
	 * Charset por defecto del documento PDF
	 *
	 * @var string
	 */
	private $charset      = "UTF-8";

	/**
	 * El nombre del documento PDF
	 *
	 * @var string
	 */
	private $filename     = null;

	/**
	 * Ruta en el servidor para guardar los documentos por defecto
	 *
	 * @var string
	 */
	private $path_to_save = UPLOADS;

	/**
	 * Path completo al documento PDF
	 *
	 * @var string
	 */
	private $path_to_file = null;

	/**
	 * Define si se hará por defecto stream de información en el explorador
	 *
	 * @var boolean
	 */
	private $streamPdf   = false;

	/**
	 * Define si se habilitan recursos remotos en Dompdf (false por defecto para mayor velocidad y seguridad)
	 *
	 * @var boolean
	 */
	private $isRemoteEnabled = false;


	public function __construct(string $content = null, bool $download = false, bool $save_to_file = false)
	{
		if ($content !== null) {
			$this->content      = $content;
			$this->filename     = generate_filename() . '.pdf';
			$this->path_to_file = $this->path_to_save . $this->filename;

			try {
				$pdf = new self();
				$pdf->create($this->filename, $this->content, $download, $save_to_file);
				return $pdf;

			} catch (DomException $e) {
				throw new Exception($e->getMessage());
			}
		}
	}

	/**
	 * Crea un nuevo documento PDF
	 *
	 * @param string|null $filename
	 * @param string $content
	 * @param boolean $download
	 * @param boolean $save_to_file
	 * @return void
	 */
	public function create(string $filename = null, string $content, bool $download = false, bool $save_to_file = false)
	{
		$this->filename     = ($filename === null ? generate_filename() : $filename) . '.pdf';
		$this->content      = $content;
		$this->path_to_file = $this->path_to_save . $this->filename;

		$dompdf = $this->buildDompdf($this->content);

		// Guardar el contenido a un archivo en disco
		if ($save_to_file === true) {
			file_put_contents($this->path_to_save . $this->filename, $dompdf->output());
		}

		// Output the generated PDF to Browser
		if ($this->streamPdf === true) {
			$dompdf->stream($this->filename, ["Attachment" => ($download === true ? true : false)]);
		}
	}

	/**
	 * Renderiza el HTML y devuelve los bytes crudos del PDF sin hacer stream directo
	 *
	 * @param string $content
	 * @return string
	 */
	public function renderOutput(string $content): string
	{
		$this->content = $content;
		$dompdf = $this->buildDompdf($this->content);
		return $dompdf->output();
	}

	/**
	 * Construye y renderiza la instancia optimizada de Dompdf
	 *
	 * @param string $content
	 * @return Dompdf
	 */
	private function buildDompdf(string $content): Dompdf
	{
		$options = new Options();
		$options->set('defaultFont'            , $this->font);
		$options->set('defaultPaperSize'       , $this->size);
		$options->set('defaultPaperOrientation', $this->orientation);
		$options->set('isRemoteEnabled'        , $this->isRemoteEnabled);
		$options->set('isFontSubsettingEnabled', false);
		$options->set('isHtml5ParserEnabled'   , true);
		$options->set('dpi'                    , 96);

		$dompdf = new Dompdf($options);
		$dompdf->loadHtml($content, $this->charset);
		$dompdf->render();

		return $dompdf;
	}

	/**
	 * Regresa el nombre del archivo PDF
	 *
	 * @return string
	 */
	public function get_filename()
	{
		return $this->filename;
	}

	/**
	 * Regresa el path completo al archivo PDF
	 *
	 * @return string
	 */
	public function get_file()
	{
		return $this->path_to_file . $this->filename;
	}

	/**
	 * Establece el tamaño del documento
	 *
	 * @param string $size
	 * @return void
	 */
	function setSize(string $size)
	{
		$this->size = $size;
	}

	/**
	 * Establece la orientación del documento disponible portrait y landscape
	 *
	 * @param string $orientation
	 * @return void
	 */
	function setOrientation(string $orientation)
	{
		$this->orientation = $orientation;
	}

	/**
	 * Define si se hará stream de la información del pdf
	 * en el explorador por defecto al crearse el PDF
	 *
	 * @param boolean $stream
	 * @return void
	 */
	function streamPdf(bool $stream)
	{
		$this->streamPdf = $stream;
	}

	/**
	 * Habilita o deshabilita la carga de recursos remotos
	 *
	 * @param boolean $enabled
	 * @return void
	 */
	function setRemoteEnabled(bool $enabled)
	{
		$this->isRemoteEnabled = $enabled;
	}

	/**
	 * Genera un reporte tabular institucional masivo directamente con Dompdf\Cpdf
	 * en tiempo lineal O(N), soportando 10,000+ registros en pocos segundos y bajo consumo de RAM.
	 *
	 * @param array $config [
	 *   'titulo'      => string,
	 *   'subtitulo'   => string,
	 *   'institucion' => string,
	 *   'aviso'       => string,
	 *   'fecha'       => string,
	 *   'footer'      => string,
	 *   'logo_left'   => string (ruta JPEG local opcional),
	 *   'logo_right'  => string (ruta JPEG local opcional),
	 *   'columns'     => [['label' => string, 'width' => float (fracción 0..1)], ...],
	 *   'rows'        => [[string, ...], ...],
	 * ]
	 * @return string Bytes binarios del PDF generado
	 */
	public function renderReporteTabular(array $config): string
	{
		// A4 horizontal (landscape): 841.89 x 595.28 pt
		$pageW = 841.89;
		$pageH = 595.28;
		$marginL = 24.0;
		$marginR = 24.0;
		$marginT = 22.0;
		$marginB = 30.0;
		$usableW = $pageW - $marginL - $marginR;

		$cpdf = new Cpdf([0, 0, $pageW, $pageH], false, '', '');
		$fontDir = APP . 'vendor/dompdf/dompdf/lib/fonts/';
		$fontRegular = $fontDir . 'Helvetica.afm';
		$fontBold = $fontDir . 'Helvetica-Bold.afm';

		// Precalcular tabla de anchos WinAnsi (256 bytes) a 1000 pt para evitar miles de llamadas a getTextWidth()
		// Nota: Cpdf::getTextWidth() y Cpdf::addText() reciben UTF-8 y convierten internamente a Windows-1252
		$cpdf->selectFont($fontRegular);
		$charWidths = [];
		for ($i = 0; $i < 256; $i++) {
			$utf8Char = ($i < 128) ? chr($i) : @mb_convert_encoding(chr($i), 'UTF-8', 'Windows-1252');
			$charWidths[$i] = ($utf8Char !== false && $utf8Char !== '')
				? $cpdf->getTextWidth(1000.0, $utf8Char)
				: 556.0;
		}
		$spaceWidth1000 = $charWidths[32] ?: 278.0;
		$ellipsisWidth1000 = ($charWidths[46] ?: 278.0) * 3.0;

		// Normaliza texto UTF-8 limpio (sin saltos/espacios redundantes) listo para Cpdf::addText()
		$cleanUtf8 = static function (string $text): string {
			$clean = trim((string)preg_replace('/\s+/u', ' ', $text));
			if ($clean === '') {
				return '-';
			}
			// Reemplazar caracteres fuera de Windows-1252 mediante transliteración segura manteniendo UTF-8 válido
			$win = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $clean);
			if ($win === false || $win === '') {
				return $clean;
			}
			$back = @mb_convert_encoding($win, 'UTF-8', 'Windows-1252');
			return ($back !== false && $back !== '') ? $back : $clean;
		};

		// Convierte UTF-8 a bytes Windows-1252 únicamente para medición rápida 1-byte/carácter y corte seguro
		$toWinBytes = static function (string $utf8Text): string {
			$clean = trim((string)preg_replace('/\s+/u', ' ', $utf8Text));
			if ($clean === '') {
				return '-';
			}
			$win = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $clean);
			return ($win !== false && $win !== '') ? $win : $clean;
		};

		$winBytesToUtf8 = static function (string $bytes): string {
			$utf8 = @mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
			return ($utf8 !== false) ? $utf8 : $bytes;
		};

		$measureFast = static function (string $utf8Text, float $size) use ($toWinBytes, $charWidths): float {
			$bytes = $toWinBytes($utf8Text);
			$len = strlen($bytes);
			$sum = 0.0;
			for ($i = 0; $i < $len; $i++) {
				$sum += $charWidths[ord($bytes[$i])] ?? 556.0;
			}
			return ($sum * $size) / 1000.0;
		};

		$wrapCell = static function (string $utf8Text, float $size, float $maxW, int $maxLines = 6) use ($toWinBytes, $winBytesToUtf8, $charWidths, $spaceWidth1000, $ellipsisWidth1000): array {
			$bytes = $toWinBytes($utf8Text);
			$limit1000 = ($maxW * 1000.0) / $size;

			// Ruta rápida: medir todo el texto en un solo pase
			$len = strlen($bytes);
			$totalW = 0.0;
			for ($i = 0; $i < $len; $i++) {
				$totalW += $charWidths[ord($bytes[$i])] ?? 556.0;
			}
			if ($totalW <= $limit1000) {
				return [$winBytesToUtf8($bytes)];
			}

			$words = explode(' ', $bytes);
			$lines = [];
			$cur = '';
			$curW = 0.0;
			$truncated = false;

			foreach ($words as $w) {
				if ($w === '') continue;
				$wLen = strlen($w);
				$wW = 0.0;
				for ($i = 0; $i < $wLen; $i++) {
					$wW += $charWidths[ord($w[$i])] ?? 556.0;
				}

				// Si una sola palabra es más ancha que la columna, cortarla limpiamente (1 byte = 1 char en Win1252)
				if ($wW > $limit1000) {
					if ($cur !== '') {
						$lines[] = $cur;
						$cur = '';
						$curW = 0.0;
						if (count($lines) >= $maxLines) {
							$truncated = true;
							break;
						}
					}
					$part = '';
					$partW = 0.0;
					for ($i = 0; $i < $wLen; $i++) {
						$cw = $charWidths[ord($w[$i])] ?? 556.0;
						if ($partW + $cw > $limit1000 && $part !== '') {
							$lines[] = $part;
							if (count($lines) >= $maxLines) {
								$truncated = true;
								break 2;
							}
							$part = $w[$i];
							$partW = $cw;
						} else {
							$part .= $w[$i];
							$partW += $cw;
						}
					}
					$cur = $part;
					$curW = $partW;
					continue;
				}

				if ($cur === '') {
					$cur = $w;
					$curW = $wW;
				} elseif ($curW + $spaceWidth1000 + $wW <= $limit1000) {
					$cur .= ' ' . $w;
					$curW += $spaceWidth1000 + $wW;
				} else {
					$lines[] = $cur;
					if (count($lines) >= $maxLines) {
						$truncated = true;
						$cur = '';
						break;
					}
					$cur = $w;
					$curW = $wW;
				}
			}

			if ($cur !== '' && count($lines) < $maxLines) {
				$lines[] = $cur;
			} elseif ($cur !== '' && count($lines) >= $maxLines) {
				$truncated = true;
			}

			if ($truncated && !empty($lines)) {
				$lastIdx = count($lines) - 1;
				$last = $lines[$lastIdx];
				while ($last !== '') {
					$lLen = strlen($last);
					$lW = 0.0;
					for ($i = 0; $i < $lLen; $i++) {
						$lW += $charWidths[ord($last[$i])] ?? 556.0;
					}
					if ($lW + $ellipsisWidth1000 <= $limit1000) {
						break;
					}
					$last = substr($last, 0, -1);
				}
				$lines[$lastIdx] = rtrim($last) . '...';
			}

			if (empty($lines)) {
				return ['-'];
			}

			// Devolver líneas en UTF-8 para que Cpdf::addText() aplique su codificación WinAnsi correctamente
			foreach ($lines as $idx => $ln) {
				$lines[$idx] = $winBytesToUtf8($ln);
			}
			return $lines;
		};

		// Paleta institucional (guinda #6b1d2f, dorado #b38e2e)
		$cGuinda    = [0.420, 0.114, 0.184];
		$cGuindaOsc = [0.329, 0.090, 0.145];
		$cDorado    = [0.702, 0.557, 0.180];
		$cTexto     = [0.133, 0.133, 0.133];
		$cGris      = [0.450, 0.450, 0.450];
		$cBorde     = [0.855, 0.855, 0.855];
		$cZebra     = [0.988, 0.973, 0.976];
		$cAvisoBg   = [0.992, 0.973, 0.976];
		$cAvisoBrd  = [0.949, 0.812, 0.835];
		$cBlanco    = [1.0, 1.0, 1.0];

		$columns = $config['columns'] ?? [];
		$colCount = count($columns);
		$colWidths = [];
		$colLabels = [];
		foreach ($columns as $col) {
			$colWidths[] = $usableW * (float)($col['width'] ?? (1.0 / max(1, $colCount)));
			$colLabels[] = $cleanUtf8(mb_strtoupper((string)($col['label'] ?? ''), 'UTF-8'));
		}

		$institucion = $cleanUtf8(mb_strtoupper((string)($config['institucion'] ?? 'Secretaría de Cultura y Turismo'), 'UTF-8'));
		$subtitulo   = $cleanUtf8(mb_strtoupper((string)($config['subtitulo'] ?? 'Sistema de Inventario Para el Acervo Cultural'), 'UTF-8'));
		$tituloDoc   = $cleanUtf8((string)($config['titulo'] ?? 'REPORTE OFICIAL DE ACERVO') . ' — ' . ($config['fecha'] ?? date('d/m/Y H:i')));
		$avisoTxt    = $cleanUtf8((string)($config['aviso'] ?? ''));
		$footerTxt   = $cleanUtf8((string)($config['footer'] ?? 'Secretaría de Cultura y Turismo — Gobierno del Estado | Sistema de Inventario Para el Acervo Cultural — Documento de Control Oficial'));

		$headerRowH = 19.0;
		$fontSize   = 7.6;
		$lineH      = 9.2;
		$padX       = 4.0;
		$padY       = 2.6;

		// Función para dibujar logo preservando proporción dentro de una caja
		$drawLogo = static function (string $imgPath, float $boxX, float $boxBottomY, float $maxW, float $maxH, bool $alignRight = false) use ($cpdf): void {
			if ($imgPath === '' || !is_file($imgPath)) return;
			$info = @getimagesize($imgPath);
			if (!$info || $info[0] <= 0 || $info[1] <= 0) return;
			$scale = min($maxW / $info[0], $maxH / $info[1]);
			$w = $info[0] * $scale;
			$h = $info[1] * $scale;
			$x = $alignRight ? ($boxX + $maxW - $w) : $boxX;
			$y = $boxBottomY + (($maxH - $h) / 2.0);
			$cpdf->addJpegFromFile($imgPath, $x, $y, $w, $h);
		};

		// Función para dibujar encabezado de tabla en la posición Y actual
		$drawTableHeader = static function (float $yTop) use (
			$cpdf, $fontBold, $fontRegular, $marginL, $usableW, $headerRowH,
			$colCount, $colWidths, $colLabels, $padX, $cGuinda, $cGuindaOsc, $cBlanco
		): float {
			$yBottom = $yTop - $headerRowH;
			$cpdf->setColor($cGuinda);
			$cpdf->filledRectangle($marginL, $yBottom, $usableW, $headerRowH);

			$cpdf->setStrokeColor($cGuindaOsc);
			$cpdf->setLineStyle(0.5);
			$cpdf->rectangle($marginL, $yBottom, $usableW, $headerRowH);

			$cpdf->selectFont($fontBold);
			$cpdf->setColor($cBlanco);
			$x = $marginL;
			$textY = $yBottom + 6.2;
			for ($c = 0; $c < $colCount; $c++) {
				if ($c > 0) {
					$cpdf->line($x, $yBottom, $x, $yTop);
				}
				$cpdf->addText($x + $padX, $textY, 7.8, $colLabels[$c]);
				$x += $colWidths[$c];
			}
			$cpdf->selectFont($fontRegular);
			return $yBottom;
		};

		// Registrar IDs de contenido de cada página para estampar pie de página + "Página X de Y" al final
		$pageContentIds = [$cpdf->currentContents];

		// ===== ENCABEZADO INSTITUCIONAL (PÁGINA 1) =====
		$y = $pageH - $marginT;
		$headerBoxH = 44.0;
		$headerBottom = $y - $headerBoxH;

		$drawLogo((string)($config['logo_left'] ?? ''), $marginL, $headerBottom + 3.0, 145.0, 38.0, false);
		$drawLogo((string)($config['logo_right'] ?? ''), $pageW - $marginR - 145.0, $headerBottom + 3.0, 145.0, 38.0, true);

		$centerX = $pageW / 2.0;
		$cpdf->selectFont($fontBold);
		$cpdf->setColor($cGuinda);
		$w1 = $cpdf->getTextWidth(11.5, $institucion);
		$cpdf->addText($centerX - ($w1 / 2.0), $y - 13.0, 11.5, $institucion);

		$cpdf->setColor($cDorado);
		$w2 = $cpdf->getTextWidth(8.5, $subtitulo);
		$cpdf->addText($centerX - ($w2 / 2.0), $y - 25.0, 8.5, $subtitulo);

		$cpdf->setColor($cTexto);
		$w3 = $cpdf->getTextWidth(9.5, $tituloDoc);
		$cpdf->addText($centerX - ($w3 / 2.0), $y - 38.0, 9.5, $tituloDoc);

		// Línea inferior guinda del encabezado
		$cpdf->setStrokeColor($cGuinda);
		$cpdf->setLineStyle(2.0);
		$cpdf->line($marginL, $headerBottom, $pageW - $marginR, $headerBottom);
		$y = $headerBottom - 8.0;

		// Caja de aviso informativo
		if ($avisoTxt !== '') {
			$avisoH = 18.0;
			$avisoBottom = $y - $avisoH;
			$cpdf->setColor($cAvisoBg);
			$cpdf->filledRectangle($marginL, $avisoBottom, $usableW, $avisoH);
			$cpdf->setStrokeColor($cAvisoBrd);
			$cpdf->setLineStyle(0.6);
			$cpdf->rectangle($marginL, $avisoBottom, $usableW, $avisoH);
			$cpdf->setColor($cGuinda);
			$cpdf->filledRectangle($marginL, $avisoBottom, 3.5, $avisoH);

			$cpdf->selectFont($fontRegular);
			$cpdf->setColor($cGuinda);
			$cpdf->addText($marginL + 9.0, $avisoBottom + 6.0, 8.2, $avisoTxt);
			$y = $avisoBottom - 8.0;
		}

		// Dibujar cabecera de la tabla en página 1
		$y = $drawTableHeader($y);

		// ===== FILAS DE DATOS =====
		$rows = $config['rows'] ?? [];
		$cpdf->selectFont($fontRegular);

		if (empty($rows)) {
			$emptyH = 26.0;
			$cpdf->setStrokeColor($cBorde);
			$cpdf->setLineStyle(0.4);
			$cpdf->rectangle($marginL, $y - $emptyH, $usableW, $emptyH);
			$cpdf->setColor($cGris);
			$msg = $cleanUtf8('No se encontraron registros con los filtros aplicados.');
			$mw = $measureFast($msg, 8.5);
			$cpdf->addText($centerX - ($mw / 2.0), $y - 16.0, 8.5, $msg);
		} else {
			$rowIdx = 0;
			$cpdf->setStrokeColor($cBorde);
			$cpdf->setLineStyle(0.35);

			foreach ($rows as $row) {
				$wrapped = [];
				$maxLines = 1;
				for ($c = 0; $c < $colCount; $c++) {
					$val = isset($row[$c]) ? (string)$row[$c] : '-';
					$ls = $wrapCell($val, $fontSize, $colWidths[$c] - ($padX * 2.0), 6);
					$wrapped[$c] = $ls;
					$cnt = count($ls);
					if ($cnt > $maxLines) {
						$maxLines = $cnt;
					}
				}

				$rowH = ($maxLines * $lineH) + ($padY * 2.0);

				// Salto de página automático con repetición de cabecera de tabla
				if (($y - $rowH) < $marginB) {
					$cpdf->newPage();
					$pageContentIds[] = $cpdf->currentContents;
					$y = $drawTableHeader($pageH - $marginT);
					$cpdf->setStrokeColor($cBorde);
					$cpdf->setLineStyle(0.35);
				}

				$rowBottom = $y - $rowH;

				// Fondo alternado sutil
				if (($rowIdx & 1) === 1) {
					$cpdf->setColor($cZebra);
					$cpdf->filledRectangle($marginL, $rowBottom, $usableW, $rowH);
				}

				// Texto de cada columna + separadores verticales
				$cpdf->setColor($cTexto);
				$x = $marginL;
				for ($c = 0; $c < $colCount; $c++) {
					$ty = $y - $padY - $fontSize + 0.5;
					foreach ($wrapped[$c] as $ln) {
						$cpdf->addText($x + $padX, $ty, $fontSize, $ln);
						$ty -= $lineH;
					}
					if ($c > 0) {
						$cpdf->line($x, $rowBottom, $x, $y);
					}
					$x += $colWidths[$c];
				}

				// Bordes izquierdo, derecho e inferior de la fila
				$cpdf->line($marginL, $rowBottom, $marginL + $usableW, $rowBottom);
				$cpdf->line($marginL, $rowBottom, $marginL, $y);
				$cpdf->line($marginL + $usableW, $rowBottom, $marginL + $usableW, $y);

				$y = $rowBottom;
				$rowIdx++;
			}
		}

		// ===== PIE DE PÁGINA Y NUMERACIÓN EN TODAS LAS PÁGINAS =====
		$totalPages = count($pageContentIds);
		$footerLineY = $marginB - 8.0;
		$footerTextY = $marginB - 18.0;

		foreach ($pageContentIds as $idx => $contentId) {
			$cpdf->reopenObject($contentId);
			$cpdf->selectFont($fontRegular);
			$cpdf->setStrokeColor($cBorde);
			$cpdf->setLineStyle(0.5);
			$cpdf->line($marginL, $footerLineY, $pageW - $marginR, $footerLineY);

			$cpdf->setColor($cGris);
			$cpdf->addText($marginL, $footerTextY, 7.2, $footerTxt);

			$pagLabel = $cleanUtf8('Página ' . ($idx + 1) . ' de ' . $totalPages);
			$pw = $measureFast($pagLabel, 7.2);
			$cpdf->addText($pageW - $marginR - $pw, $footerTextY, 7.2, $pagLabel);
			$cpdf->closeObject();
		}

		return $cpdf->output();
	}

	/**
	 * Método setter para las propiedades
	 *
	 * @param string $key
	 * @param mixed $value
	 */
	public function __set($key, $value)
	{
		if (!isset($this->{$key})) {
			throw new Exception(sprintf('No existe la propiedad %s', $key));
		}

		$this->{$key} = $value;

		return $this->{$key};
	}
}
