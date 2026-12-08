<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use DomainException;
use PDO;

/**
 * Turns a learner's handed-in photo a quarter turn (a page photographed sideways or upside down),
 * so the teacher, HOD, admin and the learner all see it upright from then on.
 *
 * The picture is saved as a new file (a new address, so no browser or phone keeps showing the old
 * one) and every mark already on it turns with it: the learner's own writing on the page
 * (student_answer_annotations) and the teacher's marks (assignment_annotations). Marks are kept as
 * fractions of the picture's width and height, so a quarter turn moves each mark's anchor point and
 * adds 90 degrees to its angle (Fabric turns an object about that anchor) - nothing else changes.
 *
 * Photos only (JPG, PNG, WEBP). PDFs are not turned here.
 */
class AnswerFileRotation
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    /**
     * @param int|null $attachmentId null = the answer's own file (assignment_answers), else one of
     *                               the extra files (assignment_answer_attachments)
     * @param string $direction 'right' (clockwise) or 'left' (anticlockwise)
     * @return array{path: string, width: int, height: int, answer_layer: ?array, marking_layer: ?array}
     */
    public static function rotate(PDO $db, int $submissionId, int $questionId, ?int $attachmentId, string $direction): array
    {
        if (!in_array($direction, ['left', 'right'], true)) {
            throw new DomainException('Turn the picture left or right.');
        }

        // the file, and the row that points at it
        if ($attachmentId === null) {
            $stmt = $db->prepare('SELECT id, student_attachment_path AS path FROM assignment_answers WHERE submission_id = ? AND question_id = ? LIMIT 1');
            $stmt->execute([$submissionId, $questionId]);
        } else {
            $stmt = $db->prepare("SELECT id, file_path AS path FROM assignment_answer_attachments WHERE id = ? AND submission_id = ? AND question_id = ? AND file_type = 'image' LIMIT 1");
            $stmt->execute([$attachmentId, $submissionId, $questionId]);
        }
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $url = (string) ($row['path'] ?? '');
        if (!$row || !str_starts_with($url, '/uploads/assignment_submissions/') || str_contains($url, '..')) {
            throw new DomainException('There is no picture to turn on this answer.');
        }
        $ext = strtolower(pathinfo($url, PATHINFO_EXTENSION));
        if (!in_array($ext, self::IMAGE_EXTENSIONS, true)) {
            throw new DomainException('Only pictures (JPG, PNG, WEBP) can be turned.');
        }
        $public = realpath(__DIR__ . '/../../public');
        $file = $public . $url;
        if (!is_file($file)) {
            throw new DomainException('The picture file is missing on the server.');
        }
        // a huge camera picture could run past PHP's memory limit while being turned (a fatal error,
        // not an exception): refuse it with a message instead
        $info = @getimagesize($file);
        if (!$info || $info[0] * $info[1] > 36_000_000) {
            throw new DomainException('This picture is too large to turn here.');
        }

        // read it upright as people see it (a phone photo may be stored sideways with a note saying
        // how to show it - browsers follow that note, so the marks were made on that view)
        $img = match ($ext) {
            'jpg', 'jpeg' => @imagecreatefromjpeg($file),
            'png' => @imagecreatefrompng($file),
            'webp' => @imagecreatefromwebp($file),
        };
        if (!$img) {
            throw new DomainException('The picture could not be opened.');
        }
        if ($ext === 'jpg' || $ext === 'jpeg') {
            $img = self::applyOrientation($img, self::jpegOrientation($file));
        }
        $oldW = imagesx($img);
        $oldH = imagesy($img);

        // GD turns anticlockwise for a positive angle
        $turned = imagerotate($img, $direction === 'right' ? 270 : 90, 0);
        // freed when it goes out of scope (PHP 8)
        if (!$turned) {
            throw new DomainException('The picture could not be turned.');
        }

        // saved beside the old one under a new name
        $dir = dirname($file);
        $base = preg_replace('/_r[0-9a-f]{6}$/', '', pathinfo($file, PATHINFO_FILENAME));
        $newName = $base . '_r' . bin2hex(random_bytes(3)) . '.' . $ext;
        $newFile = $dir . '/' . $newName;
        $ok = match ($ext) {
            'jpg', 'jpeg' => imagejpeg($turned, $newFile, 90),
            'png' => (function () use ($turned, $newFile) {
                imagesavealpha($turned, true);
                return imagepng($turned, $newFile, 6);
            })(),
            'webp' => imagewebp($turned, $newFile, 90),
        };
        $newW = imagesx($turned);
        $newH = imagesy($turned);
        // freed when it goes out of scope (PHP 8)
        if (!$ok) {
            @unlink($newFile);
            throw new DomainException('The turned picture could not be saved.');
        }
        $newUrl = dirname($url) . '/' . $newName;

        $answerLayer = null;
        $markingLayer = null;
        try {
            $db->beginTransaction();
            if ($attachmentId === null) {
                $db->prepare('UPDATE assignment_answers SET student_attachment_path = ?, updated_at = NOW() WHERE id = ?')->execute([$newUrl, $row['id']]);
                // the learner's own writing on the page
                $stmt = $db->prepare('SELECT id, annotation_data FROM student_answer_annotations WHERE submission_id = ? AND question_id = ? AND page_number = 1');
                $stmt->execute([$submissionId, $questionId]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $a) {
                    $answerLayer = self::turnLayer($a['annotation_data'], $direction, $oldW, $oldH);
                    $db->prepare('UPDATE student_answer_annotations SET annotation_data = ?, updated_at = NOW() WHERE id = ?')->execute([json_encode($answerLayer), $a['id']]);
                }
            } else {
                $db->prepare('UPDATE assignment_answer_attachments SET file_path = ? WHERE id = ?')->execute([$newUrl, $attachmentId]);
            }
            // the teacher's marks on this file
            $stmt = $db->prepare('SELECT id, annotation_data FROM assignment_annotations WHERE submission_id = ? AND question_id = ? AND page_number = 1 AND attachment_id <=> ?');
            $stmt->execute([$submissionId, $questionId, $attachmentId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $a) {
                $markingLayer = self::turnLayer($a['annotation_data'], $direction, $oldW, $oldH);
                $db->prepare('UPDATE assignment_annotations SET annotation_data = ?, updated_at = NOW() WHERE id = ?')->execute([json_encode($markingLayer), $a['id']]);
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            @unlink($newFile);
            throw $e;
        }

        // the old picture goes once nothing points at it any more
        $refs = $db->prepare('SELECT (SELECT COUNT(*) FROM assignment_answers WHERE student_attachment_path = ?) + (SELECT COUNT(*) FROM assignment_answer_attachments WHERE file_path = ?)');
        $refs->execute([$url, $url]);
        if ((int) $refs->fetchColumn() === 0) {
            @unlink($file);
            \eSpace\App\Support\AnswerImages::forget($url);
        }

        return ['path' => $newUrl, 'width' => $newW, 'height' => $newH, 'answer_layer' => $answerLayer, 'marking_layer' => $markingLayer];
    }

    /**
     * A saved layer turned a quarter turn with its picture. Positions (left/top) and scales
     * (scaleX/scaleY) are kept as fractions of the picture's width and height; only top-level
     * objects are touched (a group's children sit in the group's own space).
     */
    public static function turnLayer(?string $json, string $direction, int $w, int $h): array
    {
        $layer = json_decode((string) $json, true);
        if (!is_array($layer)) {
            return ['objects' => []];
        }
        if (empty($layer['objects']) || !is_array($layer['objects']) || $w <= 0 || $h <= 0) {
            return $layer;
        }
        foreach ($layer['objects'] as &$o) {
            if (!is_array($o)) {
                continue;
            }
            $u = (float) ($o['left'] ?? 0);
            $v = (float) ($o['top'] ?? 0);
            if ($direction === 'right') {
                $o['left'] = 1 - $v;
                $o['top'] = $u;
                $angle = (float) ($o['angle'] ?? 0) + 90;
            } else {
                $o['left'] = $v;
                $o['top'] = 1 - $u;
                $angle = (float) ($o['angle'] ?? 0) - 90;
            }
            $o['angle'] = fmod(fmod($angle, 360) + 360, 360);
            // the picture's width becomes its height: a fraction of the old width is that many
            // pixels, now measured against the new width (the old height)
            $o['scaleX'] = (float) ($o['scaleX'] ?? 0) * $w / $h;
            $o['scaleY'] = (float) ($o['scaleY'] ?? 0) * $h / $w;
        }
        unset($o);
        return $layer;
    }

    /** The EXIF orientation note (1-8) in a JPEG, read without the exif extension; 1 when none */
    public static function jpegOrientation(string $file): int
    {
        $f = @fopen($file, 'rb');
        if (!$f) {
            return 1;
        }
        try {
            if (fread($f, 2) !== "\xFF\xD8") {
                return 1;
            }
            while (!feof($f)) {
                $marker = fread($f, 2);
                if (strlen($marker) < 2 || $marker[0] !== "\xFF") {
                    return 1;
                }
                $len = unpack('n', (string) fread($f, 2))[1] ?? 0;
                if ($len < 2) {
                    return 1;
                }
                if ($marker[1] === "\xE1") {
                    $data = (string) fread($f, $len - 2);
                    if (substr($data, 0, 6) !== "Exif\0\0") {
                        continue;
                    }
                    $tiff = substr($data, 6);
                    $le = substr($tiff, 0, 2) === 'II';
                    $u16 = fn(int $o) => unpack($le ? 'v' : 'n', substr($tiff, $o, 2))[1] ?? 0;
                    $u32 = fn(int $o) => unpack($le ? 'V' : 'N', substr($tiff, $o, 4))[1] ?? 0;
                    $ifd = $u32(4);
                    $count = $u16($ifd);
                    for ($i = 0; $i < $count; $i++) {
                        $entry = $ifd + 2 + $i * 12;
                        if ($u16($entry) === 0x0112) {
                            $value = $u16($entry + 8);
                            return $value >= 1 && $value <= 8 ? $value : 1;
                        }
                    }
                    return 1;
                }
                if ($marker[1] === "\xDA") {
                    return 1; // image data starts: no orientation note before it
                }
                fseek($f, $len - 2, SEEK_CUR);
            }
            return 1;
        } finally {
            fclose($f);
        }
    }

    /** GD's anticlockwise turn, freeing the old picture */
    private static function turnImage($img, int $degrees)
    {
        $turned = imagerotate($img, $degrees, 0);
        if (!$turned) {
            return $img;
        }
        // freed when it goes out of scope (PHP 8)
        return $turned;
    }

    /** @param \GdImage $img */
    public static function applyOrientation($img, int $orientation)
    {
        $turn = fn($im, int $deg) => self::turnImage($im, $deg);
        switch ($orientation) {
            case 2: imageflip($img, IMG_FLIP_HORIZONTAL); return $img;
            case 3: return $turn($img, 180);
            case 4: imageflip($img, IMG_FLIP_VERTICAL); return $img;
            case 5: imageflip($img, IMG_FLIP_HORIZONTAL); return $turn($img, 90);
            case 6: return $turn($img, 270);
            case 7: imageflip($img, IMG_FLIP_HORIZONTAL); return $turn($img, 270);
            case 8: return $turn($img, 90);
            default: return $img;
        }
    }
}
