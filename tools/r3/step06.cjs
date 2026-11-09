module.exports = [
  {
    file: 'core/temp/client/Perfect/services.twig',
    find: `{% for service in category['services'] %}`,
    replace: `{% spaceless %}{% for service in category['services'] %}`,
  },
  {
    file: 'core/temp/client/Perfect/services.twig',
    find: `</tbody>`,
    replace: `{% endspaceless %}</tbody>`,
  },
  {
    file: 'core/lib/services_page.php',
    find: `function servicesPageFormatRate(float $rate): string`,
    replace: `function servicesPageSearchFold(string $text): string
{
    if (class_exists('Normalizer')) {
        $normalized = Normalizer::normalize($text, Normalizer::FORM_KC);
        if (is_string($normalized)) {
            $text = $normalized;
        }
    }
    // Twig 2.5 html_attr turns 4-byte characters into invalid &#xDC..; references: drop them.
    return (string) preg_replace('/[\\x{10000}-\\x{10FFFF}]/u', '', $text);
}

function servicesPageFormatRate(float $rate): string`,
  },
  {
    file: 'core/lib/services_page.php',
    find: `$serviceId . " " . $row["category_name"] . " " . $name,`,
    replace: `servicesPageSearchFold($serviceId . " " . $row["category_name"] . " " . $name),`,
  },
];