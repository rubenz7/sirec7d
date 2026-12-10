<?php

declare(strict_types=1);

namespace Concilio;

final class MemberCredential
{
    public const TEMPLATES = ['MIN','DIAC','PAS','MIS'];
    private const WIDTH = 259;
    private const HEIGHT = 163;
    private const MONTHS = [1=>'ENERO','FEBRERO','MARZO','ABRIL','MAYO','JUNIO','JULIO','AGOSTO','SEPTIEMBRE','OCTUBRE','NOVIEMBRE','DICIEMBRE'];

    public static function backgroundDirectory(): string
    {
        return dirname(__DIR__).'/storage/credenciales/plantillas';
    }

    public static function signaturePath(?string $name): ?string
    {
        if (!$name || !preg_match('/^[a-f0-9]{48}\.(jpg|png)$/D',$name)) return null;
        $path = Storage::directory('firmas/miembros').'/'.$name;
        return is_file($path) ? $path : null;
    }

    public static function issue(Kernel $k,array $user,int $id): string
    {
        $member = (new MemberDocuments($k))->member($user,$id);
        Kernel::require(empty($user['must_reset']),'Cambia tu contraseña antes de emitir una credencial.',403);
        $grade = $k->one('SELECT nombre FROM grados_ministeriales WHERE clave=?',[$member['grade']])['nombre'] ?? $member['grade'];
        $now = new \DateTimeImmutable('today',new \DateTimeZone($k->config['timezone']));
        $expires = $now->modify('+2 years');
        if ($now->format('m-d')==='02-29') $expires = $expires->modify('-1 day');
        $photo = empty($member['photo']) ? null : Storage::path($member['photo']);
        $signature = self::signaturePath($member['firma_credencial']??null);
        $pdf = self::render($member,$grade,$expires,Badges::ensure($member['com']),$photo,$signature);
        $k->audit((int)$user['id'],'member.credential.issue','member:'.$id,['emision'=>$now->format('Y-m-d'),'vence'=>$expires->format('Y-m-d')]);
        return $pdf;
    }

    public static function render(array $member,string $grade,\DateTimeImmutable $expires,string $qr,?string $photo,?string $signature): string
    {
        $design = match($member['grade']) {
            'ministro'=>'MIN', 'diacono'=>'DIAC', 'obrero'=>'PAS', 'misionero'=>'MIS', default=>null
        };
        $pdf = new \FPDF('L','mm',[self::WIDTH,self::HEIGHT]);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetTitle('Credencial ministerial');
        $pdf->AddPage();
        self::pageBackground($pdf,$design,true);
        $pdf->SetFillColor(255,255,255);
        $pdf->Rect(20,60,51,51,'F');
        $pdf->Image($qr,21,61,49,49,'PNG');
        $pdf->Rect(178.5,18,61.5,78.5,'F');
        if (!self::picture($pdf,$photo,178.5,18,61.5,78.5)) {
            self::label($pdf,'FOTOGRAFÍA PENDIENTE',178.5,54,61.5,12,'C');
        }
        self::label($pdf,$member['com'],178,99,63,19,'C');
        self::label($pdf,$grade,139,106,105,15);
        self::label($pdf,$member['first_name'],109,116,135,36);
        self::label($pdf,$member['last_name'],103,130,141,36);
        $pdf->SetTextColor(255,255,255);
        self::label($pdf,'VIGENCIA: '.self::MONTHS[(int)$expires->format('n')].' '.$expires->format('Y'),10,148,145,22,'L');
        $role = !empty($member['pastor']) ? 'PASTOR' : ($member['grade']==='misionero' ? 'MISIONERO' : '');
        if (empty($member['active'])) $role = 'INACTIVO';
        if ($role!=='') self::label($pdf,$role,157,148,87,25);
        $pdf->SetTextColor(30,30,30);
        $pdf->AddPage();
        self::pageBackground($pdf,$design,false);
        if (!self::picture($pdf,$signature,156,72,87,45)) {
            self::label($pdf,'FIRMA PENDIENTE',156,92,87,12,'C');
        }
        self::label($pdf,'* '.$member['com'].' *',119,138,125,32,'C');
        return $pdf->Output('S');
    }

    private static function pageBackground(\FPDF $pdf,?string $design,bool $front): void
    {
        if ($design) {
            $image = self::backgroundDirectory().'/'.($front?'Frente':'Atras')."_$design.jpg";
            Kernel::require(is_file($image),'Falta instalar la plantilla de credencial.',503);
            $pdf->Image($image,0,0,self::WIDTH,self::HEIGHT,'JPG');
            return;
        }
        $pdf->SetTextColor(20,33,52);
        if ($front) {
            $pdf->SetFillColor(232,239,247);
            $pdf->Rect(0,0,self::WIDTH,self::HEIGHT,'F');
            $logo = dirname(__DIR__).'/public/assets/images/logos/institucion.png';
            $pdf->SetFillColor(20,33,52);
            $pdf->Rect(0,0,self::WIDTH,48,'F');
            $pdf->Rect(0,143,self::WIDTH,20,'F');
            $pdf->Image($logo,14,12,105);
            self::label($pdf,'CREDENCIAL DE MIEMBRO',17,49,145,22,'L');
        } else {
            self::label($pdf,'IGLESIA DE DIOS (7º DÍA) A.R.',15,19,224,22,'L');
            $pdf->SetFillColor(232,239,247);
            $pdf->Rect(153,69,93,52,'F');
            self::label($pdf,'FIRMA',156,122,87,16,'C');
        }
        $pdf->SetTextColor(30,30,30);
    }

    private static function label(\FPDF $pdf,string $value,float $x,float $y,float $width,int $size,string $align='R'): void
    {
        $value = mb_convert_encoding(mb_strtoupper($value),'Windows-1252','UTF-8');
        $pdf->SetFont('Helvetica','B',$size);
        while ($size>5 && $pdf->GetStringWidth($value)>$width-2) $pdf->SetFontSize(--$size);
        $pdf->SetXY($x,$y);
        $pdf->Cell($width,10,$value,0,0,$align);
    }

    private static function picture(\FPDF $pdf,?string $path,float $x,float $y,float $width,float $height): bool
    {
        if (!$path || !is_file($path)) return false;
        $image = @getimagesize($path);
        $type = match($image[2]??null) { IMAGETYPE_PNG=>'PNG', IMAGETYPE_JPEG=>'JPG', IMAGETYPE_WEBP=>'WEBP', default=>null };
        if (!$image || !$type) return false;
        $scale = min($width/$image[0],$height/$image[1]);
        $w = $image[0]*$scale;
        $h = $image[1]*$scale;
        $temporary = null;
        if ($type==='WEBP') {
            $decoded = @imagecreatefromwebp($path);
            if (!$decoded) return false;
            $temporary = tempnam(sys_get_temp_dir(),'sirec-cred-');
            if (!$temporary) return false;
        }
        try {
            if ($temporary) {
                imagealphablending($decoded,false);
                imagesavealpha($decoded,true);
                if (!imagepng($decoded,$temporary)) return false;
                $path = $temporary;
                $type = 'PNG';
            }
            $pdf->Image($path,$x+($width-$w)/2,$y+($height-$h)/2,$w,$h,$type);
        } finally {
            if ($temporary) unlink($temporary);
        }
        return true;
    }
}
