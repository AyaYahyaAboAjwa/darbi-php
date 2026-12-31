<?php
// A small browser for the tests: keeps cookies, reads the form token, follows redirects.
declare(strict_types=1);

final class Browser
{
    public int $status = 0;
    public string $body = '';
    /** Where the last redirect led, or the page asked for. */
    public string $url = '';
    public string $headers = '';
    private CurlHandle $curl;

    public function __construct(private readonly string $base)
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_COOKIEFILE => '',
            CURLOPT_TIMEOUT => 20,
        ]);
    }

    public function get(string $page): self
    {
        curl_setopt($this->curl, CURLOPT_HTTPGET, true);
        return $this->send($page);
    }

    /** Fills and sends a form. The token comes from the page that is open now. */
    public function post(string $page, array $fields): self
    {
        if (!isset($fields['form_token']) && preg_match('/name="form_token" value="(\w+)"/', $this->body, $match)) {
            $fields['form_token'] = $match[1];
        }
        $hasFile = (bool) array_filter($fields, fn ($value) => $value instanceof CURLFile);
        curl_setopt_array($this->curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $hasFile ? $fields : http_build_query($fields)]);
        return $this->send($page);
    }

    public function cookie(): ?string
    {
        foreach (curl_getinfo($this->curl, CURLINFO_COOKIELIST) as $line) {
            $parts = explode("\t", $line);
            if ($parts[5] === 'darbi_session') {
                return $parts[6];
            }
        }
        return null;
    }

    public function sees(string $text): bool
    {
        return str_contains(html_entity_decode($this->body, ENT_QUOTES), $text);
    }

    private function send(string $page): self
    {
        $this->headers = '';
        curl_setopt($this->curl, CURLOPT_URL, $this->base . '/' . $page);
        curl_setopt($this->curl, CURLOPT_HEADERFUNCTION, function ($curl, $line) {
            $this->headers .= $line;
            return strlen($line);
        });
        $body = curl_exec($this->curl);
        if ($body === false) {
            throw new RuntimeException("$page: " . curl_error($this->curl));
        }
        $this->body = $body;
        $this->status = curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);
        $this->url = substr(curl_getinfo($this->curl, CURLINFO_EFFECTIVE_URL), strlen($this->base) + 1);
        return $this;
    }
}
