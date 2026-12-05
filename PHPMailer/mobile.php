<?php
// This legacy SMS test endpoint had embedded mail credentials and was not
// part of the authenticated course assessment workflow.
http_response_code(410);
header('Content-Type: text/plain; charset=UTF-8');
echo 'This legacy SMS test endpoint is disabled. Use the authenticated account recovery page.';
