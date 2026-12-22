<?php
/** Runtime checks use a fixture form and rendered prices, never place an order. */
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\commerce_price\Price;

$order = \Drupal::entityTypeManager()->getStorage('commerce_order')->load((int) getenv('BALTO_REVIEW_ORDER'));
if (!$order || $order->getState()->getId() !== 'draft' || $order->getEmail() !== 'balto-review@example.invalid') throw new RuntimeException('An isolated draft is required.');
$flow = \Drupal::service('commerce_checkout.checkout_order_manager')->getCheckoutFlow($order)->getPlugin();
$state = (new FormState())->setFormObject($flow);
$actual = ['#step_id' => 'review'];
vet_api_form_alter($actual, $state, 'vet_checkout');
$terms = $actual['balto_terms'];
class BaltoTermsFixtureForm extends FormBase {
  public bool $submitted = FALSE;
  public function __construct(private array $terms, private string $suffix) {}
  public function getFormId() { return 'balto_terms_fixture_' . $this->suffix; }
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form['balto_terms'] = $this->terms;
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => 'Submit fixture'];
    return $form;
  }
  public function submitForm(array &$form, FormStateInterface $form_state) { $this->submitted = TRUE; }
}
foreach ([0, 1] as $value) {
  $fixture = new BaltoTermsFixtureForm($terms, (string) $value);
  $state = (new FormState())->setValues($value ? ['balto_terms' => 1] : []);
  \Drupal::formBuilder()->submitForm($fixture, $state);
  if (($value === 0 && (!$state->hasAnyErrors() || $fixture->submitted)) || ($value === 1 && ($state->hasAnyErrors() || !$fixture->submitted))) { print json_encode(['case' => $value, 'required' => $terms['#required'], 'submitted' => $fixture->submitted, 'errors' => $state->getErrors(), 'values' => $state->getValues()]) . PHP_EOL; throw new RuntimeException('Consent validation failed.'); }
  $state->clearErrors();
  \Drupal::messenger()->deleteAll();
  echo 'OK: server validates terms ' . ($value ? 'accepted' : 'missing, even without browser validation') . ".\n";
}
$renderer = \Drupal::service('renderer');
foreach ([FALSE, TRUE] as $adjusted) {
  $build = ['#type' => 'inline_template', '#template' => "{% include '@vet_theme/templates/commerce-order-total-summary.html.twig' %}", '#context' => [
    'attributes' => new \Drupal\Core\Template\Attribute(),
    'totals' => ['subtotal' => new Price('10.00', 'PEN'), 'total' => new Price($adjusted ? '15.00' : '10.00', 'PEN'), 'adjustments' => $adjusted ? [['type' => 'fee', 'label' => 'Ajuste verificado', 'amount' => new Price('5.00', 'PEN')]] : []],
  ]];
  $html = (string) $renderer->renderInIsolation($build);
  if (str_contains($html, 'order-total-line__subtotal') !== $adjusted || ($adjusted && !str_contains($html, 'Ajuste verificado'))) throw new RuntimeException('Total breakdown failed.');
  echo 'OK: ' . ($adjusted ? 'real adjustments retain subtotal and breakdown' : 'identical subtotal is omitted') . ".\n";
}
echo "No orders submitted, no payments executed.\n";
