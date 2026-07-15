//counter

$(".counter").each(function () {
  var $this = $(this),
    countTo = $this.attr("data-countto");
  countDuration = parseInt($this.attr("data-duration"));
  $({ counter: $this.text() }).animate(
    {
      counter: countTo
    },
    {
      duration: countDuration,
      easing: "linear",
      step: function () {
        // Add a plus symbol before the counter value
        $this.text( Math.floor(this.counter) + "+");
      },
      complete: function () {
        // Remove the plus symbol if needed
        $this.text(this.counter + "+" );
      }
    }
  );
});
